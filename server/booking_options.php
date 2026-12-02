<?php
declare(strict_types=1);

function rm_booking_product(array $catalogue, string $field, string $value): ?array {
    foreach ($catalogue['products'] as $product) {
        if (($product[$field] ?? null) === $value) return $product;
    }
    return null;
}

/** Defaults for offers published before booking options were editable. */
function rm_booking_option_config(array $product): array {
    if (isset($product['booking_options']) && is_array($product['booking_options'])) {
        return $product['booking_options'];
    }
    $vacuum = ['id'=>'odkurzacz', 'label'=>'Odkurzacz przemysłowy w zestawie', 'vacuum'=>true];
    $paper = ['id'=>'papier', 'label'=>'Papier ścierny', 'mode'=>'unit', 'amount'=>5];
    return match ($product['id'] ?? '') {
        '6ab6cfbd73d86' => [
            $vacuum + ['mode'=>'bundle', 'amount'=>100],
            ['id'=>'tarcze-stalco', 'label'=>'Tarcze diamentowe Stalco', 'mode'=>'unit', 'amount'=>25],
        ],
        '6abd5dfc9d518' => [
            $vacuum + ['mode'=>'daily', 'amount'=>40],
            ['id'=>'tarcza-beton', 'label'=>'Tarcza do betonu (rozliczana wg zużycia)', 'mode'=>'usage'],
            ['id'=>'tarcza-subit', 'label'=>'Tarcza do subitu, lepiku i powłok', 'mode'=>'daily', 'amount'=>150],
        ],
        '693ecbe87b9af', '693980243f70c' => [$vacuum + ['mode'=>'bundle', 'amount'=>90]],
        '6939555d972d7' => [
            ['id'=>'t-racer', 'label'=>'Przystawka do mycia kostki T-Racer', 'mode'=>'bundle', 'amount'=>210],
        ],
        '69388418830b8' => [
            ['id'=>'proszek-mr760', 'label'=>'Proszek Karcher MR 760 (porcje po 100 g)', 'mode'=>'unit', 'amount'=>10],
        ],
        '69384693e2cb9' => [
            ['id'=>'odkurzacz', 'label'=>$vacuum['label'], 'mode'=>'linked', 'bundle_id'=>'69385df56774a'],
            $paper,
        ],
        '69385df56774a' => [$paper],
        default => [],
    };
}

function rm_booking_options(array $product, array $catalogue): array {
    $options = [];
    foreach (rm_booking_option_config($product) as $row) {
        $option = ['id'=>$row['id'], 'label'=>$row['label']];
        switch ($row['mode']) {
            case 'linked':
                $bundle = rm_booking_product($catalogue, 'id', $row['bundle_id']);
                if ($bundle === null) continue 2;
                $option += ['bundle'=>$bundle['name'], 'set_rate'=>$bundle['price_pln_per_day'],
                    'deposit'=>$bundle['deposit_pln']];
                break;
            case 'bundle':
                $option['set_rate'] = $row['amount'];
                break;
            case 'daily':
                $option['daily_price'] = $row['amount'];
                break;
            case 'unit':
                $option['unit_price'] = $row['amount'];
                break;
        }
        if (!empty($row['vacuum'])) $option['vacuum'] = true;
        $options[] = $option;
    }
    return $options;
}

function rm_booking_option_price_text(array $option): string {
    $format = static fn($price) => rtrim(rtrim(number_format((float)$price, 2, ',', ' '), '0'), ',');
    if (isset($option['set_rate'])) return $format($option['set_rate']).' zł/doba za zestaw';
    if (isset($option['daily_price'])) return '+'.$format($option['daily_price']).' zł/doba';
    if (isset($option['unit_price'])) return $format($option['unit_price']).' zł/szt.';
    return '';
}

function rm_render_booking_options(array $product): string {
    $products = [];
    foreach (rm_booking_option_config($product) as $row) {
        if ($row['mode'] !== 'linked') continue;
        $path = __DIR__.'/data.json';
        $raw = is_file($path) ? file_get_contents($path) : false;
        $catalogue = $raw === false ? [] : json_decode($raw, true);
        foreach (is_array($catalogue) ? $catalogue : [] as $bundle) {
            if (($bundle['id'] ?? null) === $row['bundle_id']) {
                $products[] = ['id'=>$bundle['id'], 'name'=>$bundle['name'],
                    'price_pln_per_day'=>$bundle['price'], 'deposit_pln'=>$bundle['deposit']];
                break;
            }
        }
        break;
    }
    $options = rm_booking_options($product, ['products'=>$products]);
    if (!$options) return '';
    $html = '<section class="mb-5" data-rm-booking-options><h3 class="text-lg font-bold mb-2">Dodatki do rezerwacji</h3><ul class="list-disc pl-5 space-y-2">';
    foreach ($options as $option) {
        $price = rm_booking_option_price_text($option);
        $html .= '<li>'.htmlspecialchars($option['label'], ENT_QUOTES, 'UTF-8');
        if ($price !== '') $html .= ' <strong class="inline-block">'.htmlspecialchars($price, ENT_QUOTES, 'UTF-8').'</strong>';
        $html .= '</li>';
    }
    return $html.'</ul></section>';
}

function rm_booking_public_product(array $product, array $catalogue): array {
    $public = ['name'=>$product['name'], 'rate'=>$product['price_pln_per_day'], 'deposit'=>$product['deposit_pln']];
    $options = rm_booking_options($product, $catalogue);
    if ($options) {
        $public['options'] = array_map(fn($option) => array_diff_key($option, ['vacuum'=>true, 'bundle'=>true]), $options);
    }
    return $public;
}

/** The customer sends option IDs and quantities only. Labels, prices and equipment come from the server. */
function rm_booking_selected_options(mixed $raw, array $product, array $catalogue): array {
    if ($raw === '') return [];
    $quantities = is_string($raw) && strlen($raw) <= 500 ? json_decode($raw) : null;
    if (!$quantities instanceof stdClass) throw new InvalidArgumentException('Wybierz dodatki z formularza.');

    $options = array_column(rm_booking_options($product, $catalogue), null, 'id');
    $selected = [];
    foreach ((array)$quantities as $id=>$count) {
        $option = $options[$id] ?? null;
        if ($option === null || !is_int($count) || $count < 1 || $count > (isset($option['unit_price']) ? 99 : 1)) {
            throw new InvalidArgumentException('Sprawdź wybrane dodatki i ich liczbę.');
        }
        $selected[] = $option + ['quantity'=>$count];
    }
    return $selected;
}

function rm_booking_bundle_name(string $base, array $selected): string {
    foreach ($selected as $option) {
        if (isset($option['bundle'])) return $option['bundle'];
    }
    return $base;
}

/** Use the same physical pool as standalone and multi-equipment bookings. */
function rm_booking_options_available(array $candidate, array $selected, array $items, array $assets): bool {
    $candidate['equipment'] = rm_booking_bundle_name($candidate['equipment'], $selected);
    foreach ($selected as $option) {
        if (!empty($option['vacuum'])) {
            $candidate['additional_items'] = [['line_id'=>'odkurzacz', 'equipment'=>'Odkurzacz przemysłowy']];
            return rm_assign_rental_items($candidate, $items, $assets, true) === '';
        }
    }
    $picked = rm_auto_pick_asset($candidate, $items, $assets);
    return ($picked['error'] ?? '') === '' && !empty($picked['asset']['id']);
}

/** Preserve the options in the existing request summary read by the panel and Android inbox. */
function rm_booking_options_note(array $product, array $selected, string $note): string {
    $lines = [];
    $rate = $product['price_pln_per_day'];
    $dailyAdditions = 0;
    foreach ($selected as $option) {
        $label = $option['label'];
        if (isset($option['unit_price'])) $label .= ' × '.$option['quantity'].' ('.$option['unit_price'].' zł/szt.)';
        $lines[] = '• '.$label;
        $rate = $option['set_rate'] ?? $rate;
        $dailyAdditions += $option['daily_price'] ?? 0;
    }
    $summary = "Wybrane dodatki:\n".implode("\n", $lines)."\nStawka za wynajem z wybranymi opcjami: ".($rate + $dailyAdditions).' zł/doba.';
    return trim($note) === '' ? $summary : $summary."\n\nWiadomość klienta:\n".$note;
}

/** Called under the same reservation and inventory locks as the existing request writer. */
function rm_booking_apply_request_options(array $input, array $catalogue, array $items, array $assets): array {
    if (($input['booking_options'] ?? '') === '') return $input;
    $name = $input['equipment'] ?? null;
    $product = is_string($name) ? rm_booking_product($catalogue, 'name', $name) : null;
    if ($product === null) throw new InvalidArgumentException('Wybierz sprzęt z aktualnego katalogu.');
    $selected = rm_booking_selected_options($input['booking_options'], $product, $catalogue);
    unset($input['booking_options']);
    if (!$selected) return $input;

    $candidate = [
        'id'=>'booking-options-probe', 'equipment'=>$name,
        'start_date'=>$input['start_date'] ?? null, 'time'=>$input['time'] ?? null,
    ] + rm_booking_duration($input);
    if (!rm_booking_options_available($candidate, $selected, $items, $assets)) {
        throw new InvalidArgumentException('Wybrany sprzęt lub odkurzacz nie jest już dostępny w tym terminie. Wybierz inny termin lub zmień dodatki.');
    }
    $note = $input['customer_message'] ?? '';
    if (!is_string($note)) throw new InvalidArgumentException('Wpisz poprawną wiadomość.');
    $summary = rm_booking_options_note($product, $selected, $note);
    if (mb_strlen($summary, 'UTF-8') > 2000) throw new InvalidArgumentException('Skróć wiadomość, aby zmieściła się razem z listą dodatków.');
    $input['customer_message'] = $summary;
    $input['equipment'] = rm_booking_bundle_name($name, $selected);
    return $input;
}
