package pl.rentmor.protokol;

import android.app.Activity;
import android.app.AlertDialog;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.Spinner;
import android.widget.TextView;

import java.time.Month;
import java.time.YearMonth;
import java.time.format.TextStyle;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.TreeSet;
import java.util.function.Consumer;

final class RentalReportPeriodDialog {
    private RentalReportPeriodDialog() {}

    static AlertDialog show(Activity activity, List<Integer> years, YearMonth current,
                            Consumer<List<YearMonth>> onDownload) {
        TreeSet<YearMonth> selected = new TreeSet<>();
        selected.add(current);
        ArrayList<YearMonth> visibleMonths = new ArrayList<>(12);
        LinearLayout form = new LinearLayout(activity);
        form.setOrientation(LinearLayout.VERTICAL);
        int inset = Math.round(24 * activity.getResources().getDisplayMetrics().density);
        form.setPadding(inset, inset / 2, inset, inset / 2);

        TextView instructions = new TextView(activity);
        instructions.setText("Wybierz miesiące. Możesz zaznaczyć miesiące z kilku lat.");
        form.addView(instructions);
        Spinner year = new Spinner(activity);
        year.setContentDescription("Rok raportu");
        ArrayAdapter<Integer> yearAdapter = new ArrayAdapter<>(activity,
                android.R.layout.simple_spinner_item, years);
        yearAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        year.setAdapter(yearAdapter);
        year.setSelection(years.indexOf(current.getYear()));
        form.addView(year, new LinearLayout.LayoutParams(-1, -2));

        Button wholeYear = new Button(activity);
        wholeYear.setAllCaps(false);
        form.addView(wholeYear);
        CheckBox[] boxes = new CheckBox[12];
        Locale polish = new Locale("pl", "PL");
        for (int i = 0; i < boxes.length; i += 2) {
            LinearLayout row = new LinearLayout(activity);
            form.addView(row, new LinearLayout.LayoutParams(-1, -2));
            for (int j = i; j < i + 2; j++) {
                boxes[j] = new CheckBox(activity);
                boxes[j].setText(Month.of(j + 1).getDisplayName(TextStyle.FULL_STANDALONE, polish));
                row.addView(boxes[j], new LinearLayout.LayoutParams(0, -2, 1));
            }
        }
        TextView count = new TextView(activity);
        count.setAccessibilityLiveRegion(View.ACCESSIBILITY_LIVE_REGION_POLITE);
        form.addView(count);
        ScrollView scroll = new ScrollView(activity);
        scroll.addView(form);

        AlertDialog dialog = new AlertDialog.Builder(activity)
                .setTitle("Pobierz statystyki najmu")
                .setView(scroll)
                .setNegativeButton("Anuluj", null)
                .setPositiveButton("Pobierz PDF", (d, w) -> onDownload.accept(new ArrayList<>(selected)))
                .show();
        Runnable update = () -> {
            count.setText("Liczba wybranych miesięcy: " + selected.size());
            boolean all = selected.containsAll(visibleMonths);
            wholeYear.setText(all ? "Odznacz cały rok" : "Zaznacz cały rok");
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(!selected.isEmpty());
        };
        Runnable showYear = () -> {
            int yearNumber = (Integer) year.getSelectedItem();
            visibleMonths.clear();
            for (int i = 0; i < boxes.length; i++) {
                YearMonth month = YearMonth.of(yearNumber, i + 1);
                visibleMonths.add(month);
                CheckBox box = boxes[i];
                box.setOnCheckedChangeListener(null);
                box.setChecked(selected.contains(month));
                box.setOnCheckedChangeListener((control, checked) -> {
                    if (checked) selected.add(month);
                    else selected.remove(month);
                    update.run();
                });
            }
            update.run();
        };
        wholeYear.setOnClickListener(v -> {
            if (selected.containsAll(visibleMonths)) selected.removeAll(visibleMonths);
            else selected.addAll(visibleMonths);
            showYear.run();
        });
        year.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override public void onItemSelected(AdapterView<?> parent, View v, int position, long id) {
                showYear.run();
            }
            @Override public void onNothingSelected(AdapterView<?> parent) {}
        });
        showYear.run();
        return dialog;
    }
}
