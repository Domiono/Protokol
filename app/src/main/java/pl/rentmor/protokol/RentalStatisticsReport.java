package pl.rentmor.protokol;

import org.json.JSONArray;
import org.json.JSONObject;

import java.time.LocalDate;
import java.time.YearMonth;
import java.time.temporal.ChronoUnit;
import java.util.ArrayList;
import java.util.Collection;
import java.util.Collections;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.TreeMap;
import java.util.TreeSet;

/** Aggregate values for a shareable report. Amounts are in grosz. */
final class RentalStatisticsReport {
    final List<Month> months = new ArrayList<>();
    final List<BundleUse> bundledEquipment = new ArrayList<>();
    final FinanceAnalytics.Bucket total;
    final List<EquipmentRow> equipment;
    int undated, invalid, pending, expensesWithoutEquipment;
    long addons, generalCosts, generalInvestments;

    static final class EquipmentRow {
        final String name;
        final int rentals, days, missingDays;
        final long income, loss, cost, investment;

        EquipmentRow(EquipmentAnalytics.Model model) {
            name = model.name;
            rentals = model.rentals;
            income = model.income;
            loss = model.losses;
            cost = model.runningCosts;
            investment = model.investments;
            days = model.knownDays;
            missingDays = model.missingDays;
        }

        long result() { return income - loss - cost - investment; }
    }

    static final class Month {
        final YearMonth month;
        final FinanceAnalytics.Bucket totals;
        final List<EquipmentRow> equipment;

        Month(YearMonth month, FinanceAnalytics.Report finance, EquipmentAnalytics.Snapshot models) {
            this.month = month;
            totals = new FinanceAnalytics.Bucket(finance.start, finance.end);
            add(totals, finance);
            equipment = equipmentRows(models);
        }
    }

    static final class BundleUse {
        final String name;
        int items, days, missingDays;

        BundleUse(String name) { this.name = name; }
    }

    private static final class MonthInput {
        final JSONArray rentals = new JSONArray();
        final JSONArray expenses = new JSONArray();
    }

    private RentalStatisticsReport(FinanceAnalytics.Bucket total, List<EquipmentRow> equipment) {
        this.total = total;
        this.equipment = equipment;
    }

    private static LocalDate rentalDate(JSONObject rental) {
        return FinanceAnalytics.date(rental.optString(rental.optBoolean("settled")
                ? "settled_at" : "start_date"));
    }

    static List<Integer> years(JSONArray rentals, JSONArray expenses, YearMonth current) {
        TreeSet<Integer> years = new TreeSet<>(Collections.reverseOrder());
        years.add(current.getYear());
        for (int i = 0; i < rentals.length(); i++) {
            JSONObject row = rentals.optJSONObject(i);
            LocalDate date = row == null ? null : rentalDate(row);
            if (date != null) years.add(date.getYear());
        }
        for (int i = 0; i < expenses.length(); i++) {
            JSONObject row = expenses.optJSONObject(i);
            LocalDate date = row == null ? null : FinanceAnalytics.date(row.optString("date"));
            if (date != null) years.add(date.getYear());
        }
        return new ArrayList<>(years);
    }

    static RentalStatisticsReport calculate(JSONArray rentals, JSONArray expenses, JSONArray catalog,
                                            JSONArray assets, Collection<YearMonth> selection) {
        TreeMap<YearMonth, MonthInput> inputs = new TreeMap<>();
        for (YearMonth month : selection) inputs.put(month, new MonthInput());
        if (inputs.isEmpty()) throw new IllegalArgumentException("Wybierz co najmniej jeden miesiąc.");
        JSONArray selectedRentals = new JSONArray(), selectedExpenses = new JSONArray();
        int undated = 0;
        for (int i = 0; i < rentals.length(); i++) {
            JSONObject rental = rentals.optJSONObject(i);
            if (rental == null) continue;
            LocalDate date = rentalDate(rental);
            if (date == null) {
                if (rental.optBoolean("settled")) undated++;
                continue;
            }
            MonthInput input = inputs.get(YearMonth.from(date));
            if (input != null) {
                input.rentals.put(rental);
                if (rental.optBoolean("settled")) selectedRentals.put(rental);
            }
        }
        for (int i = 0; i < expenses.length(); i++) {
            JSONObject expense = expenses.optJSONObject(i);
            if (expense == null) continue;
            LocalDate date = FinanceAnalytics.date(expense.optString("date"));
            if (date == null) {
                undated++;
                continue;
            }
            MonthInput input = inputs.get(YearMonth.from(date));
            if (input != null) {
                input.expenses.put(expense);
                selectedExpenses.put(expense);
            }
        }
        EquipmentAnalytics.Snapshot models = EquipmentAnalytics.calculate(
                selectedRentals, selectedExpenses, null, null);
        Map<String, String> assetNames = new HashMap<>();
        for (int i = 0; i < assets.length(); i++) {
            JSONObject asset = assets.optJSONObject(i);
            if (asset == null || asset.optString("equipment").trim().isEmpty()) continue;
            String name = asset.optString("equipment");
            if (!asset.optString("id").isEmpty()) assetNames.put(asset.optString("id"), name);
            EquipmentAnalytics.model(models, name);
        }
        for (int i = 0; i < catalog.length(); i++) {
            String name = catalog.optString(i);
            if (!name.trim().isEmpty()) EquipmentAnalytics.model(models, name);
        }
        FinanceAnalytics.Bucket total = new FinanceAnalytics.Bucket(inputs.firstKey().atDay(1),
                inputs.lastKey().atEndOfMonth());
        RentalStatisticsReport report = new RentalStatisticsReport(total, equipmentRows(models));
        report.undated = undated;
        report.expensesWithoutEquipment = models.unassignedExpenses;

        Map<String, BundleUse> bundleUses = new LinkedHashMap<>();
        for (Map.Entry<YearMonth, MonthInput> entry : inputs.entrySet()) {
            YearMonth month = entry.getKey();
            MonthInput input = entry.getValue();
            FinanceAnalytics.Report monthly = FinanceAnalytics.calculate(input.rentals, input.expenses,
                    month.atDay(1), month.atEndOfMonth(), 2);
            EquipmentAnalytics.Snapshot monthlyModels = EquipmentAnalytics.calculate(
                    input.rentals, input.expenses, monthly.start, monthly.end);
            report.months.add(new Month(month, monthly, monthlyModels));
            add(total, monthly);
            report.invalid += monthly.invalid;
            report.pending += monthly.pending;
            report.addons += monthly.addonTotal();
            for (JSONObject settled : monthly.records) countBundle(bundleUses, assetNames, settled);
        }
        report.generalCosts = total.cost;
        report.generalInvestments = total.investment;
        for (EquipmentRow row : report.equipment) {
            report.generalCosts -= row.cost;
            report.generalInvestments -= row.investment;
        }
        report.bundledEquipment.addAll(bundleUses.values());
        report.bundledEquipment.sort((a, b) -> a.name.compareToIgnoreCase(b.name));
        return report;
    }

    private static List<EquipmentRow> equipmentRows(EquipmentAnalytics.Snapshot snapshot) {
        List<EquipmentRow> rows = new ArrayList<>();
        for (EquipmentAnalytics.Model model : snapshot.sorted(0)) rows.add(new EquipmentRow(model));
        return rows;
    }

    private static void add(FinanceAnalytics.Bucket sum, FinanceAnalytics.Bucket entry) {
        sum.rentals += entry.rentals;
        sum.income += entry.income;
        sum.loss += entry.loss;
        sum.cost += entry.cost;
        sum.investment += entry.investment;
    }

    private static void countBundle(Map<String, BundleUse> uses, Map<String, String> assets, JSONObject rental) {
        if (!RentalItems.hasExtras(rental) && !RentalRules.needsVacuum(rental)) return;
        int days = FinanceAnalytics.billedRentalDays(rental);
        countBundleItem(uses, assets, rental, days);
        JSONArray extras = rental.optJSONArray("additional_items");
        if (extras != null) for (int i = 0; i < extras.length(); i++) {
            JSONObject item = extras.optJSONObject(i);
            if (item != null) countBundleItem(uses, assets, item, days);
        }
    }

    private static void countBundleItem(Map<String, BundleUse> uses, Map<String, String> assets,
                                        JSONObject item, int days) {
        String name = assets.getOrDefault(item.optString("asset_id"), item.optString("equipment"));
        countUse(uses, name, days);
        if (RentalRules.needsVacuum(item)) {
            countUse(uses, assets.getOrDefault(item.optString("vacuum_asset_id"),
                    "Odkurzacz przemysłowy (model nieprzypisany)"), days);
        }
    }

    private static void countUse(Map<String, BundleUse> uses, String label, int days) {
        String name = EquipmentAnalytics.clean(label);
        BundleUse row = uses.computeIfAbsent(EquipmentAnalytics.modelKey(name), key -> new BundleUse(name));
        row.items++;
        if (days > 0) row.days += days;
        else row.missingDays++;
    }

    String fileName() {
        YearMonth first = months.get(0).month;
        YearMonth last = months.get(months.size() - 1).month;
        if (months.size() == 1) return "RentMor-statystyki-" + first + ".pdf";
        if (months.size() == 12 && first.getYear() == last.getYear())
            return "RentMor-statystyki-" + first.getYear() + ".pdf";
        boolean consecutive = first.until(last, ChronoUnit.MONTHS) + 1 == months.size();
        return "RentMor-statystyki-" + (consecutive ? "" : "wybrane-") + first + "_" + last + ".pdf";
    }
}
