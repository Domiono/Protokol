package pl.rentmor.protokol;

import android.content.Context;
import android.text.Editable;
import android.text.InputFilter;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.Spinner;
import android.widget.TextView;
import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Arrays;

final class BookingOptionsEditor {
    private static final String[] MODES = {"bundle", "daily", "unit", "usage"};
    private static final String[] LABELS = {"Cena całego zestawu za dobę", "Dopłata za dobę",
            "Cena za sztukę", "Według zużycia lub do ustalenia"};
    private static final int LIMIT = 12;

    private final Context context;
    private final LinearLayout list;
    private final Button add;
    private final ArrayList<Row> rows = new ArrayList<>();
    private Runnable onChange = () -> {};
    private String revision;
    private boolean restoring;

    private static final class Row {
        final String id;
        final boolean linked;
        final EditText label, price;
        final Spinner mode;
        final CheckBox vacuum;

        Row(String id, boolean linked, EditText label, EditText price, Spinner mode, CheckBox vacuum) {
            this.id = id;
            this.linked = linked;
            this.label = label;
            this.price = price;
            this.mode = mode;
            this.vacuum = vacuum;
        }

        String pricingMode() {
            return linked ? "linked" : MODES[mode.getSelectedItemPosition()];
        }
    }

    BookingOptionsEditor(Context context, LinearLayout parent, JSONObject source) {
        this.context = context;
        TextView heading = new TextView(context);
        heading.setText("Dodatki do rezerwacji");
        heading.setTextSize(17);
        parent.addView(heading);
        list = new LinearLayout(context);
        list.setOrientation(LinearLayout.VERTICAL);
        parent.addView(list);
        add = new Button(context);
        add.setText("Dodaj opcję");
        add.setOnClickListener(v -> addRow(new JSONObject(), true));
        parent.addView(add);
        restore(source);
    }

    private void addRow(JSONObject value, boolean focus) {
        if (rows.size() >= LIMIT) return;
        LinearLayout rowView = new LinearLayout(context);
        rowView.setOrientation(LinearLayout.VERTICAL);
        EditText label = new EditText(context);
        label.setSingleLine(true);
        label.setHint("Nazwa dodatku");
        label.setFilters(new InputFilter[] {new InputFilter.LengthFilter(140)});
        label.setText(value.optString("label"));
        rowView.addView(label);

        String pricingMode = value.optString("mode", "bundle");
        boolean linked = "linked".equals(pricingMode);
        Spinner mode = new Spinner(context);
        mode.setContentDescription("Sposób rozliczenia");
        ArrayAdapter<String> adapter = new ArrayAdapter<>(context, android.R.layout.simple_spinner_item, LABELS);
        adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        mode.setAdapter(adapter);
        mode.setSelection(Math.max(0, Arrays.asList(MODES).indexOf(pricingMode)));

        EditText price = new EditText(context);
        price.setHint("Kwota (zł)");
        price.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        price.setText(value.optString("amount"));
        CheckBox vacuum = new CheckBox(context);
        vacuum.setText("Sprawdzaj też dostępność odkurzacza przemysłowego");
        vacuum.setChecked(value.optBoolean("vacuum"));
        Row row = new Row(value.optString("id"), linked, label, price, mode, vacuum);
        if (linked) {
            TextView detail = new TextView(context);
            detail.setText("Stawka z oferty zestawu. Cenę zmienisz, edytując ofertę zestawu.");
            rowView.addView(detail);
        } else {
            rowView.addView(mode);
            rowView.addView(price);
            rowView.addView(vacuum);
            updateFields(row);
            mode.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                private String previous = row.pricingMode();
                @Override public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    updateFields(row);
                    if (!previous.equals(row.pricingMode())) {
                        previous = row.pricingMode();
                        changed();
                    }
                }
                @Override public void onNothingSelected(AdapterView<?> parent) {}
            });
            watch(price);
            vacuum.setOnCheckedChangeListener((button, checked) -> changed());
        }
        watch(label);
        rows.add(row);
        Button remove = new Button(context);
        remove.setText("Usuń dodatek");
        remove.setOnClickListener(v -> {
            rows.remove(row);
            list.removeView(rowView);
            add.setEnabled(true);
            changed();
        });
        rowView.addView(remove);
        list.addView(rowView);
        add.setEnabled(rows.size() < LIMIT);
        if (focus) label.requestFocus();
        changed();
    }

    private void updateFields(Row row) {
        String mode = row.pricingMode();
        row.price.setVisibility("usage".equals(mode) ? View.GONE : View.VISIBLE);
        row.vacuum.setVisibility("unit".equals(mode) ? View.GONE : View.VISIBLE);
    }

    private void watch(EditText field) {
        field.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence value, int start, int count, int after) {}
            @Override public void onTextChanged(CharSequence value, int start, int before, int count) { changed(); }
            @Override public void afterTextChanged(Editable value) {}
        });
    }

    private void changed() {
        if (!restoring) onChange.run();
    }

    void setOnChange(Runnable callback) { onChange = callback; }

    void restore(JSONObject source) {
        restoring = true;
        try {
            revision = source.optString("booking_options_revision", revision);
            rows.clear();
            list.removeAllViews();
            add.setEnabled(true);
            JSONArray saved = source.optJSONArray("booking_options");
            if (saved != null) {
                for (int i = 0; i < saved.length(); i++) {
                    JSONObject row = saved.optJSONObject(i);
                    if (row != null) addRow(row, false);
                }
            }
        } finally {
            restoring = false;
        }
    }

    JSONObject snapshot() throws JSONException {
        JSONObject result = new JSONObject();
        applyTo(result);
        return result;
    }

    void applyTo(JSONObject target) throws JSONException {
        JSONArray values = new JSONArray();
        for (Row row : rows) {
            String mode = row.pricingMode();
            JSONObject value = new JSONObject();
            value.put("id", row.id);
            value.put("label", row.label.getText().toString());
            value.put("mode", mode);
            if (!row.linked && !"usage".equals(mode)) value.put("amount", row.price.getText().toString());
            if (!row.linked && !"unit".equals(mode)) value.put("vacuum", row.vacuum.isChecked());
            values.put(value);
        }
        target.put("booking_options", values);
        target.put("booking_options_revision", revision);
    }
}
