package pl.rentmor.protokol;

import org.json.JSONArray;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;

import java.time.YearMonth;
import java.util.Arrays;
import java.util.Collections;

import static org.junit.Assert.*;

@RunWith(RobolectricTestRunner.class)
@Config(sdk = 34)
public class RentalStatisticsReportTest {
    @Test public void totalsMatchSelectedMonthsAndIncludeGeneralCosts() throws Exception {
        JSONArray rentals = new JSONArray("["
                + "{\"settled\":true,\"start_date\":\"2025-12-30\",\"settled_at\":\"2026-01-01\",\"equipment\":\"Puzzi\","
                + "\"income\":150.20,\"loss\":5,\"settlement\":{\"days\":2,\"extra\":15}},"
                + "{\"settled\":true,\"settled_at\":\"2026-02-13\",\"equipment\":\"Puzzi\",\"income\":999,\"loss\":0},"
                + "{\"settled\":true,\"settled_at\":\"2026-03-31 18:00\",\"equipment\":\"puzzi - wynajem\",\"income\":100,\"loss\":0},"
                + "{\"settled\":true,\"settled_at\":\"2026-04-01\",\"equipment\":\"Puzzi\",\"income\":1000,\"loss\":0},"
                + "{\"settled\":true,\"settled_at\":\"2026-03-25\",\"equipment\":\"Ukośnica\",\"income\":\"brak\",\"loss\":0},"
                + "{\"settled\":true,\"equipment\":\"Puzzi\",\"income\":100,\"loss\":0},"
                + "{\"start_date\":\"2026-01-21\",\"equipment\":\"Puzzi\"},"
                + "{\"start_date\":\"2026-02-21\",\"equipment\":\"Puzzi\"}]");
        JSONArray expenses = new JSONArray("["
                + "{\"date\":\"2026-01-01\",\"equipment_name\":\"PUZZI\",\"amount\":20,\"type\":\"expense\"},"
                + "{\"date\":\"2026-03-31\",\"equipment_name\":\"Puzzi\",\"amount\":50,\"type\":\"investment\"},"
                + "{\"date\":\"2026-03-06\",\"amount\":7.10,\"type\":\"expense\"},"
                + "{\"date\":\"2026-01-04\",\"amount\":25,\"type\":\"investment\"},"
                + "{\"date\":\"2026-02-15\",\"amount\":19,\"type\":\"expense\"},"
                + "{\"date\":\"2026-02-30\",\"amount\":33,\"type\":\"expense\"}]");
        YearMonth jan = YearMonth.of(2026, 1), mar = YearMonth.of(2026, 3);
        RentalStatisticsReport report = RentalStatisticsReport.calculate(rentals, expenses,
                new JSONArray("[\"Puzzi\",\"Żyrafa\"]"), new JSONArray(), Arrays.asList(mar, jan, jan));

        assertEquals(2, report.months.size());
        assertEquals(jan, report.months.get(0).month);
        assertEquals(mar, report.months.get(1).month);
        assertEquals(2, report.total.rentals);
        assertEquals(1, report.pending);
        assertEquals(25020, report.total.income);
        assertEquals(500, report.total.loss);
        assertEquals(2710, report.total.cost);
        assertEquals(7500, report.total.investment);
        assertEquals(14310, report.total.result());
        assertEquals(1500, report.addons);
        assertEquals(710, report.generalCosts);
        assertEquals(2500, report.generalInvestments);
        assertEquals(2, report.undated);
        assertEquals(1, report.invalid);
        assertEquals(2, report.equipment.get(0).days);
        assertEquals(1, report.equipment.get(0).missingDays);
        assertEquals("Żyrafa", report.equipment.get(1).name);
        assertEquals(0, report.equipment.get(1).rentals);
    }

    @Test public void packageRevenueIsCountedOnceAndUseIsAttributedToComponents() throws Exception {
        JSONArray rentals = new JSONArray("[{\"settled\":true,\"settled_at\":\"2026-10-15\","
                + "\"equipment\":\"Żyrafa - wynajem\",\"needs_vacuum\":true,\"vacuum_asset_id\":\"vac\","
                + "\"customer_name\":\"DANE KLIENTA\",\"phone\":\"000000001\","
                + "\"additional_items\":[{\"equipment\":\"Młot - wynajem\",\"line_id\":\"1\"}],"
                + "\"income\":120,\"loss\":0,\"settlement\":{\"days\":3}}]");
        JSONArray assets = new JSONArray("[{\"id\":\"vac\",\"equipment\":\"Odkurzacz\"}]");
        RentalStatisticsReport report = RentalStatisticsReport.calculate(rentals, new JSONArray(),
                new JSONArray(), assets, Collections.singleton(YearMonth.of(2026, 10)));

        assertEquals(12000, report.total.income);
        assertEquals(1, report.total.rentals);
        assertEquals("Żyrafa + Młot", report.equipment.get(0).name);
        assertEquals(12000, report.equipment.get(0).income);
        assertEquals(3, report.bundledEquipment.size());
        for (RentalStatisticsReport.BundleUse row : report.bundledEquipment) {
            assertEquals(1, row.items);
            assertEquals(3, row.days);
        }
    }

    @Test public void calendarYearAndEmptyMonthsArePreserved() {
        YearMonth january = YearMonth.of(2025, 1);
        java.util.List<YearMonth> months = new java.util.ArrayList<>();
        for (int i = 0; i < 12; i++) months.add(january.plusMonths(i));
        JSONArray empty = new JSONArray();
        RentalStatisticsReport report = RentalStatisticsReport.calculate(empty, empty, empty, empty, months);
        assertEquals(12, report.months.size());
        assertEquals(0, report.total.result());
        assertEquals("RentMor-statystyki-2025.pdf", report.fileName());
    }

    @Test public void yearsIncludeOlderCostAndPendingRecords() throws Exception {
        JSONArray rentals = new JSONArray("[{\"settled\":true,\"settled_at\":\"2021-12-31\"},"
                + "{\"start_date\":\"2025-09-10\"}]");
        JSONArray costs = new JSONArray("[{\"date\":\"2023-02-16\"}]");
        assertEquals(Arrays.asList(2026, 2025, 2023, 2021),
                RentalStatisticsReport.years(rentals, costs, YearMonth.of(2026, 12)));
    }
}
