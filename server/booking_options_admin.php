<?php
declare(strict_types=1);
require_once __DIR__.'/booking_options.php';

const RM_BOOKING_OPTION_LIMIT = 12;

function rm_booking_option_modes(): array {
    return ['bundle'=>'Cena całego zestawu za dobę', 'daily'=>'Dopłata za dobę',
        'unit'=>'Cena za sztukę', 'usage'=>'Według zużycia lub do ustalenia'];
}

function rm_booking_option_revision(array $product): string {
    return hash('sha256', json_encode(rm_booking_option_config($product), JSON_THROW_ON_ERROR));
}

function rm_booking_option_editor(array $product): array {
    return ['booking_options_revision'=>rm_booking_option_revision($product),
        'booking_options'=>rm_booking_option_config($product)];
}

function rm_save_booking_options(array $old, array $input): array {
    if (!array_key_exists('booking_options_revision',$input) && !array_key_exists('booking_options',$input)) return [];
    $revision = $input['booking_options_revision'] ?? null;
    if (!is_string($revision) || !hash_equals(rm_booking_option_revision($old), $revision)) {
        throw new InvalidArgumentException('Dodatki zmieniły się w drugim edytorze. Odśwież ofertę przed zapisem.');
    }
    // A web form with all rows removed submits the revision by itself.
    $raw = $input['booking_options'] ?? [];
    if (!is_array($raw) || count($raw) > RM_BOOKING_OPTION_LIMIT) {
        throw new InvalidArgumentException('Możesz dodać do 12 dodatków.');
    }
    $previous = array_column(rm_booking_option_config($old), null, 'id');
    $options = [];
    $setPrice = false;
    $vacuumUsed = false;
    foreach ($raw as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Sprawdź dane dodatku.');
        $id = $row['id'] ?? '';
        $label = $row['label'] ?? '';
        $mode = $row['mode'] ?? '';
        if (!is_string($id) || !is_string($label) || !is_string($mode)
            || !preg_match('/^[a-z0-9-]{0,32}$/D', $id)
            || !preg_match('/^.{1,140}$/usD', trim($label)) || preg_match('/[\x00-\x1f\x7f]/', $label)) {
            throw new InvalidArgumentException('Podaj nazwę dodatku (do 140 znaków).');
        }
        $linked = ($previous[$id]['mode'] ?? null) === 'linked';
        if ((!isset(rm_booking_option_modes()[$mode]) && $mode !== 'linked') || ($mode === 'linked') !== $linked) {
            throw new InvalidArgumentException('Wybierz sposób rozliczenia dodatku.');
        }
        if ($id === '') $id = 'opcja-'.bin2hex(random_bytes(6));
        elseif (!isset($previous[$id])) throw new InvalidArgumentException('Dodatek został zmieniony. Odśwież ofertę.');
        if (isset($options[$id])) throw new InvalidArgumentException('Sprawdź powtórzone dodatki.');

        $vacuum = in_array($row['vacuum'] ?? false, [true, '1'], true);
        if ((($vacuum || $linked) && $vacuumUsed) || ($vacuum && in_array($mode, ['unit','linked'], true))) {
            throw new InvalidArgumentException('Odkurzacz z kalendarza możesz przypisać do jednej opcji wynajmu.');
        }
        $vacuumUsed = $vacuumUsed || $vacuum || $linked;
        if ($linked || $mode === 'bundle') {
            if ($setPrice) throw new InvalidArgumentException('Przy jednej ofercie ustaw jedną cenę całego zestawu.');
            $setPrice = true;
        }
        $option = ['id'=>$id, 'label'=>trim($label), 'mode'=>$mode];
        if ($linked) {
            $option['bundle_id'] = $previous[$id]['bundle_id'];
        } elseif ($mode !== 'usage') {
            $amount = $row['amount'] ?? '';
            if (!is_string($amount) && !is_int($amount) && !is_float($amount)) {
                throw new InvalidArgumentException('Podaj prawidłową kwotę dodatku.');
            }
            $amount = str_replace(',', '.', trim((string)$amount));
            if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $amount)) {
                throw new InvalidArgumentException('Podaj kwotę dodatku od 0 do 999999,99 zł.');
            }
            $option['amount'] = 0 + $amount;
        }
        if ($vacuum) $option['vacuum'] = true;
        $options[$id] = $option;
    }
    return ['booking_options'=>array_values($options)];
}

/** Remove the old price phrases only from known legacy offers, preserving the rest of the description. */
function rm_booking_remove_legacy_price_text(array $product, string $text): string {
    $price = '\d+(?:[,.]\d{1,2})?\h*zł';
    $patterns = match ($product['id'] ?? '') {
        '6ab6cfbd73d86' => [
            "^\h*Zestaw:\h*Bruzdownica z odkurzaczem\h+$price\h+za dobę\.?\h*\r?$",
            "^\h*Możliwość dokupienia tarcz diamentowych firmy Stalco\h*[-–]\h*$price\h+za tarczę\.?\h*\r?$",
        ],
        '6abd5dfc9d518' => [
            "^\h*Możliwość wynaj[eę]cia z odkurzaczem\h*\+\h*$price\h*(?:/\h*)?(?:za\h+)?dob[aeę]\.?\h*\r?$",
            "^\h*Tarcza do powłok plastycznych, subitu, lepiku, kleju elastycznego\h*[-–]\h*$price\h*(?:/\h*)?dob[aeę]\.?\h*\r?$",
        ],
        '693ecbe87b9af', '693980243f70c' => [
            "^\h*Możliwość wynajęcia z odkurzacz(?:em|a) Bosch gas 25\h*l\.?\h*(?:-\h*całkowity koszt\h+$price\h*doba|Doba za zestaw\h+$price)\.?\h*\r?$",
        ],
        '69388418830b8' => [
            "^\h*Możliwość dokupienia profesjonalnego proszku Karcher MR 760 oa 100 gram w cenie\h+$price\.?\h*\r?$",
        ],
        default => [],
    };
    foreach ($patterns as $pattern) {
        $text = preg_replace('~'.$pattern.'\n?~imu', '', $text) ?? $text;
    }
    if (in_array($product['id'] ?? '', ['69384693e2cb9','69385df56774a'], true)) {
        $text = preg_replace("~(Możliwość dokupienia papieru ściernego)\h*[:–-]\h*$price\h*/\h*szt\.?\h*(\(gr[^)]+\))~iu", '$1 $2', $text) ?? $text;
    }
    if (($product['id'] ?? '') === '6939555d972d7') {
        $text = preg_replace("~(Z zestawem do mycia kostki\h*[-–]\h*przystawka T-racer 30cm\.?\h*\r?\n)(?:\h*\r?\n)*\h*- Cena\h+$price\h*/\h*doba\.?\h*~iu", '$1', $text) ?? $text;
    }
    return trim($text);
}
