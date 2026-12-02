<?php
if (empty($is_logged)) { http_response_code(404); exit; }
$rm_option_editor = rm_booking_option_editor($edit_item ?? []);
$rm_option_escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$rm_option_row = static function (array $row, int $index = 0) use ($rm_option_escape): void {
    $mode = $row['mode'] ?? 'bundle';
    $field = 'block w-full p-2 border rounded-xl bg-white';
    $name = 'booking_options['.$index.']';
    ?>
    <div class="grid gap-3 p-3 mb-3 border rounded-xl bg-white" data-booking-row>
        <input type="hidden" name="<?= $name ?>[id]" data-booking-field="id" value="<?= $rm_option_escape($row['id'] ?? '') ?>">
        <label>Nazwa dodatku
            <input class="<?= $field ?>" type="text" name="<?= $name ?>[label]" data-booking-field="label" maxlength="140"
                   value="<?= $rm_option_escape($row['label'] ?? '') ?>" required>
        </label>
        <?php if ($mode === 'linked'): ?>
            <input type="hidden" name="<?= $name ?>[mode]" data-booking-field="mode" value="linked">
            <p class="text-sm">Stawka z oferty zestawu. Cenę zmienisz, edytując ofertę zestawu.</p>
        <?php else: ?>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>Sposób rozliczenia
                    <select class="<?= $field ?>" name="<?= $name ?>[mode]" data-booking-field="mode">
                        <?php foreach (rm_booking_option_modes() as $key=>$label): ?>
                            <option value="<?= $key ?>" <?= $mode === $key ? 'selected' : '' ?>><?= $rm_option_escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label data-booking-amount>Kwota (zł)
                    <input class="<?= $field ?>" type="number" name="<?= $name ?>[amount]" inputmode="decimal" min="0" max="999999.99" step="0.01"
                           data-booking-field="amount" value="<?= $rm_option_escape($row['amount'] ?? '') ?>">
                </label>
            </div>
            <label>
                <input type="checkbox" name="<?= $name ?>[vacuum]" data-booking-field="vacuum" value="1" <?= !empty($row['vacuum']) ? 'checked' : '' ?>>
                Sprawdzaj też dostępność odkurzacza przemysłowego
            </label>
        <?php endif; ?>
        <button type="button" class="justify-self-start p-2 border rounded-xl" data-booking-remove>Usuń dodatek</button>
    </div>
    <?php
};
?>
<fieldset class="bg-slate-50 p-4 rounded-2xl border border-slate-200">
    <legend class="font-black">Dodatki do rezerwacji</legend>
    <input type="hidden" name="booking_options_revision" value="<?= $rm_option_escape($rm_option_editor['booking_options_revision']) ?>">
    <div data-booking-rows>
        <?php foreach ($rm_option_editor['booking_options'] as $index=>$row) $rm_option_row($row, $index); ?>
    </div>
    <button type="button" class="p-2 border rounded-xl" data-booking-add>Dodaj opcję</button>
    <template data-booking-template><?php $rm_option_row([]); ?></template>
</fieldset>
<script>
(() => {
    const fieldset = document.currentScript.previousElementSibling;
    const rows = fieldset.querySelector('[data-booking-rows]');
    const add = fieldset.querySelector('[data-booking-add]');
    const template = fieldset.querySelector('[data-booking-template]');
    const update = () => {
        for (const [index, row] of [...rows.children].entries()) {
            for (const field of row.querySelectorAll('[data-booking-field]')) {
                field.name = 'booking_options[' + index + '][' + field.dataset.bookingField + ']';
            }
            const mode = row.querySelector('[data-booking-field="mode"]').value;
            const amount = row.querySelector('[data-booking-amount]');
            if (amount) {
                amount.hidden = mode === 'usage';
                amount.querySelector('input').required = !amount.hidden;
                amount.querySelector('input').disabled = amount.hidden;
            }
            const vacuum = row.querySelector('[data-booking-field="vacuum"]');
            if (vacuum) vacuum.disabled = mode === 'unit';
        }
        add.disabled = rows.children.length >= <?= RM_BOOKING_OPTION_LIMIT ?>;
    };
    add.addEventListener('click', () => {
        rows.append(template.content.cloneNode(true));
        update();
        rows.lastElementChild.querySelector('[data-booking-field="label"]').focus();
    });
    rows.addEventListener('change', update);
    rows.addEventListener('click', event => {
        const remove = event.target.closest('[data-booking-remove]');
        if (!remove) return;
        remove.closest('[data-booking-row]').remove();
        update();
        add.focus();
    });
    update();
})();
</script>
