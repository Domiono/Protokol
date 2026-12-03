<?php
declare(strict_types=1);

const COPY_ID = '6abd5dfc9d518';
const COPY_NOTE = 'Aktualne stawki dodatków znajdziesz w sekcji „Dodatki do rezerwacji”. Kaucja jest podana poniżej.';
const COPY_WEAR = '50 zł za każde rozpoczęte 0,5 mm zużycia tarczy do betonu.';
const COPY_VACUUM_OLD = 'Według aktualnej oferty odkurzacz można dobrać za dodatkowe 40 zł za dobę; przed rezerwacją potwierdź zgodność osprzętu i dostępność.';
const COPY_VACUUM_NEW = 'Odkurzacz możesz zaznaczyć w formularzu rezerwacji. Aktualna dopłata jest w sekcji „Dodatki do rezerwacji”. Przed pracą potwierdź zgodność osprzętu.';
const COPY_WEAR_OLD = '50 zł za każde rozpoczęte 0,5 mm. Przykładowo zużycie powyżej 0 do 0,5 mm oznacza 50 zł, a powyżej 0,5 mm do 1 mm — 100 zł.';
const COPY_WEAR_NEW = 'aktualną stawkę i jednostkę rozliczenia podano w sekcji „Opis” powyżej.';

function replace_copy_fragment(string $value, string $old, string $new): string {
    if (str_contains($value, $new) && !str_contains($value, $old)) return $value;
    if (substr_count($value, $old) !== 1) throw new RuntimeException('Unexpected catalogue copy');
    return str_replace($old, $new, $value);
}

function change_grinder_copy(string $raw): string {
    $items = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Unexpected catalogue shape');
    $matched = array_keys(array_filter($items, static fn($p) => is_object($p) && ($p->id ?? '') === COPY_ID));
    if (count($matched) !== 1) throw new RuntimeException('Expected exactly one grinder');
    $i = $matched[0];
    $p = $items[$i];
    $o = $p->offer_content ?? null;
    if (!str_contains((string)($p->name ?? ''), '250mm') || !is_object($o) || !is_string($p->desc ?? null)
        || !str_contains($p->desc, COPY_WEAR) || !is_array($o->questions ?? null)) {
        throw new RuntimeException('Unexpected grinder details');
    }
    $replacements = [];
    $expect = static function(string $old, string $new) use (&$replacements): string {
        if ($old !== $new) $replacements[] = [$old, $new];
        return $new;
    };
    $desc = replace_copy_fragment($p->desc, 'Możliwość wynajecia z odkurzaczem + 40 zł doba.', 'Odkurzacz można dodać w formularzu rezerwacji.');
    $desc = replace_copy_fragment($desc, 'Tarcza do powłok plastycznych, subitu, lepiku, kleju elastycznego - 150 zł doba', 'Tarczę do powłok plastycznych, subitu, lepiku i kleju elastycznego możesz wybrać w sekcji „Dodatki do rezerwacji”.');
    $p->desc = $expect($p->desc, $desc);
    $oldNote = 'Koszt wynajmu: sama szlifierka 150 zł/doba; z odkurzaczem 190 zł/doba (odkurzacz +40 zł/doba). Zużycie tarczy do betonu dodatkowo: 50 zł za każde rozpoczęte 0,5 mm. Kaucja jest podana poniżej.';
    if (!in_array($o->price_note ?? null, [$oldNote, COPY_NOTE], true)) throw new RuntimeException('Unexpected price note');
    $o->price_note = $expect($o->price_note, COPY_NOTE);
    foreach ([
        'Czy szlifierka do betonu może pracować na mokro i na sucho?' => [COPY_VACUUM_OLD, COPY_VACUUM_NEW],
        'Ile kosztuje zużycie tarczy do betonu?' => [COPY_WEAR_OLD, COPY_WEAR_NEW],
    ] as $question => [$old, $new]) {
        $rows = array_values(array_filter($o->questions, static fn($q) => is_object($q) && ($q->question ?? null) === $question));
        if (count($rows) !== 1 || !is_string($rows[0]->answer ?? null)) throw new RuntimeException('Unexpected grinder FAQ');
        $rows[0]->answer = $expect($rows[0]->answer, replace_copy_fragment($rows[0]->answer, $old, $new));
    }
    if ($replacements === []) return $raw;
    $counts = array_fill(0, count($replacements), 0);
    $result = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/s', static function ($match) use ($replacements, &$counts) {
        $value = json_decode($match[0], false, 512, JSON_THROW_ON_ERROR);
        foreach ($replacements as $i => [$old, $new]) {
            if ($value !== $old) continue;
            $counts[$i]++;
            return json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        return $match[0];
    }, $raw);
    if ($result === null || array_unique($counts) !== [0=>1]
        || json_encode(json_decode($result, false, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR)
           !== json_encode($items, JSON_THROW_ON_ERROR)) throw new RuntimeException('Copy-only verification refused');
    return $result;
}
