package pl.rentmor.protokol;

import android.content.ContentResolver;
import android.content.ContentValues;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Typeface;
import android.graphics.pdf.PdfDocument;
import android.net.Uri;
import android.os.Environment;
import android.provider.MediaStore;

import java.io.IOException;
import java.io.OutputStream;
import java.math.BigDecimal;
import java.time.LocalDate;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.function.BooleanSupplier;

final class RentalStatisticsPdf {
    private static final int WIDTH = 595, HEIGHT = 842;
    private static final int LEFT = 36, RIGHT = WIDTH - LEFT, CONTENT = RIGHT - LEFT, BOTTOM = 786;
    private static final int NAVY = 0xff172b43, MUTED = 0xff475569, PALE = 0xffeff3f8;
    private static final int YELLOW = 0xffffcc18, WHITE = 0xffffffff;
    private static final int LINE = 13, PAD = 5;
    private static final Locale PL = new Locale("pl", "PL");
    private static final int[] EQUIPMENT_WIDTHS = {162, 34, 36, 61, 52, 59, 57, 62};
    private static final String[] EQUIPMENT_HEADERS = {
            "Sprzęt lub zestaw", "Najmy", "Doby*", "Przychód", "Straty", "Bieżące", "Zakupy", "Wynik"
    };

    private final PdfDocument document;
    private final Paint paint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private PdfDocument.Page page;
    private Canvas canvas;
    private int pageNumber, y;

    private RentalStatisticsPdf(PdfDocument document) { this.document = document; }

    static Uri save(ContentResolver resolver, RentalStatisticsReport report, BooleanSupplier isAdmin)
            throws IOException {
        ContentValues metadata = new ContentValues();
        metadata.put(MediaStore.Downloads.DISPLAY_NAME, report.fileName());
        metadata.put(MediaStore.Downloads.MIME_TYPE, "application/pdf");
        metadata.put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS + "/RentMor");
        metadata.put(MediaStore.Downloads.IS_PENDING, 1);
        Uri file = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, metadata);
        if (file == null) throw new IOException("Nie można utworzyć pliku PDF.");
        boolean saved = false;
        try {
            try (OutputStream out = resolver.openOutputStream(file)) {
                if (out == null) throw new IOException("Nie można zapisać pliku PDF.");
                write(report, out);
            }
            if (!isAdmin.getAsBoolean()) throw new IOException("Dostęp do statystyk wygasł.");
            ContentValues ready = new ContentValues();
            ready.put(MediaStore.Downloads.IS_PENDING, 0);
            if (resolver.update(file, ready, null, null) != 1)
                throw new IOException("Nie można udostępnić zapisanego pliku PDF.");
            saved = true;
            return file;
        } finally {
            if (!saved) resolver.delete(file, null, null);
        }
    }

    static void write(RentalStatisticsReport report, OutputStream out) throws IOException {
        PdfDocument document = new PdfDocument();
        RentalStatisticsPdf pdf = new RentalStatisticsPdf(document);
        try {
            try { pdf.render(report); }
            finally { if (pdf.page != null) pdf.finishPage(); }
            document.writeTo(out);
        } finally {
            document.close();
        }
    }

    private void render(RentalStatisticsReport report) {
        nextPage();
        text("Statystyki najmu", LEFT, y + 20, 25, NAVY, true);
        y += 33;
        StringBuilder selected = new StringBuilder();
        for (RentalStatisticsReport.Month month : report.months) {
            if (selected.length() > 0) selected.append(", ");
            selected.append(month.month);
        }
        paragraph("Miesiące raportu · " + selected, NAVY);
        paragraph("Dane zapisane w aplikacji RentMor · eksport " + LocalDate.now(), MUTED);
        y += 9;
        cards(report.total);
        paragraph("Rozliczone najmy · " + report.total.rentals
                + "     Nierozliczone rezerwacje · " + report.pending, NAVY);
        paragraph("Wynik przed zakupami sprzętu · " + amount(report.total.result() + report.total.investment)
                + " zł     Dodatki w przychodzie · " + amount(report.addons) + " zł", MUTED);
        paragraph("Koszty bez wskazanego sprzętu (" + report.expensesWithoutEquipment + " wpisów) · "
                + amount(report.generalCosts) + " zł bieżących i "
                + amount(report.generalInvestments) + " zł zakupów.", MUTED);
        if (report.undated > 0 || report.invalid > 0) {
            paragraph("Zapisy pominięte w obliczeniach · " + report.undated
                    + " bez prawidłowej daty w historii, " + report.invalid
                    + " z nieprawidłową kwotą w wybranych miesiącach.", MUTED);
        }

        List<String[]> monthRows = new ArrayList<>();
        for (RentalStatisticsReport.Month month : report.months)
            monthRows.add(financeRow(month.month.toString(), month.totals));
        monthRows.add(financeRow("Razem", report.total));
        table("Podsumowanie miesięcy · kwoty w zł",
                new int[]{87, 50, 77, 70, 77, 77, 85},
                new String[]{"Miesiąc", "Najmy", "Przychód", "Straty", "Bieżące", "Zakupy", "Wynik"},
                monthRows);
        paragraph("Najmy i straty przypadają na miesiąc rozliczenia. Koszty i zakupy przypadają na miesiąc kosztu. "
                + "Rezerwacje nierozliczone są liczone według daty rozpoczęcia.", MUTED);
        paragraph("Wynik to przychód po odjęciu strat, kosztów bieżących i zakupów sprzętu.", MUTED);

        table("Sprzęt i zestawy w wybranym okresie · kwoty w zł",
                EQUIPMENT_WIDTHS, EQUIPMENT_HEADERS, equipmentRows(report.equipment));
        paragraph("* Doby z rozliczeń lub zapisanych terminów. Znak + oznacza częściowe dane o dobach, "
                + "a kreska brak zapisanej liczby dób.", MUTED);
        if (!report.bundledEquipment.isEmpty()) {
            List<String[]> rows = new ArrayList<>();
            for (RentalStatisticsReport.BundleUse use : report.bundledEquipment) {
                rows.add(new String[]{use.name, String.valueOf(use.items), days(use.days, use.missingDays)});
            }
            table("Sprzęt użyty w zestawach", new int[]{299, 112, 112},
                    new String[]{"Sprzęt", "Wynajęte sztuki", "Doby*"}, rows);
            paragraph("Każda sztuka w zestawie ma osobną pozycję w zestawieniu użycia. "
                    + "Kwota z wielopozycyjnej rezerwacji widnieje przy całym zestawie.", MUTED);
        }
        if (report.months.size() > 1) for (RentalStatisticsReport.Month month : report.months) {
            if (!month.equipment.isEmpty()) {
                table("Sprzęt i zestawy · " + month.month + " · kwoty w zł",
                        EQUIPMENT_WIDTHS, EQUIPMENT_HEADERS, equipmentRows(month.equipment));
            }
        }
    }

    private void cards(FinanceAnalytics.Bucket totals) {
        int gap = 9, width = (CONTENT - gap * 2) / 3;
        String[] labels = {"Przychód", "Łączne koszty", "Wynik po kosztach"};
        long[] numbers = {totals.income, totals.costs(), totals.result()};
        ensureSpace(64);
        for (int i = 0; i < labels.length; i++) {
            int x = LEFT + i * (width + gap);
            rect(x, y, x + width, y + 51, i == 2 ? NAVY : PALE);
            int ink = i == 2 ? WHITE : NAVY;
            text(labels[i], x + 10, y + 17, 10, ink, true);
            String value = amount(numbers[i]) + " zł";
            style(19, ink, true);
            float size = Math.min(19f, 19f * (width - 20) / paint.measureText(value));
            text(value, x + 10, y + 39, size, ink, true);
        }
        y += 62;
    }

    private static String[] financeRow(String label, FinanceAnalytics.Bucket row) {
        return new String[]{label, String.valueOf(row.rentals), amount(row.income), amount(row.loss),
                amount(row.cost), amount(row.investment), amount(row.result())};
    }

    private static List<String[]> equipmentRows(List<RentalStatisticsReport.EquipmentRow> equipment) {
        List<String[]> rows = new ArrayList<>();
        for (RentalStatisticsReport.EquipmentRow row : equipment) {
            rows.add(new String[]{row.name, String.valueOf(row.rentals), days(row.days, row.missingDays),
                    amount(row.income), amount(row.loss), amount(row.cost), amount(row.investment),
                    amount(row.result())});
        }
        return rows;
    }

    private static String days(int days, int missingDays) {
        return missingDays == 0 ? String.valueOf(days) : (days == 0 ? "—" : days + "+");
    }

    private static String amount(long grosz) {
        return String.format(PL, "%,.2f", BigDecimal.valueOf(grosz, 2));
    }

    private void table(String title, int[] widths, String[] headers, List<String[]> rows) {
        ensureSpace(77);
        tableHeading(title, widths, headers);
        if (rows.isEmpty()) paragraph("Brak zapisów dla sprzętu w wybranym okresie.", MUTED);
        for (int index = 0; index < rows.size(); index++) {
            String[] cells = rows.get(index);
            List<List<String>> wrapped = wrapCells(cells, widths, false);
            int lines = rowLines(wrapped);
            int offset = 0;
            while (offset < lines) {
                int fits = (BOTTOM - y - 2 * PAD) / LINE;
                int remaining = lines - offset;
                if (fits < 1 || (fits < remaining && remaining <= 6 && offset == 0)) {
                    nextPage();
                    tableHeading(title + " (cd.)", widths, headers);
                    fits = (BOTTOM - y - 2 * PAD) / LINE;
                }
                int count = Math.min(remaining, fits);
                drawRow(wrapped, widths, offset, count, index % 2 == 0 ? PALE : WHITE, NAVY, false);
                offset += count;
            }
        }
        y += 12;
    }

    private void tableHeading(String title, int[] widths, String[] headers) {
        text(title, LEFT, y + 14, 14, NAVY, true);
        y += 23;
        List<List<String>> wrapped = wrapCells(headers, widths, true);
        drawRow(wrapped, widths, 0, rowLines(wrapped), NAVY, WHITE, true);
    }

    private List<List<String>> wrapCells(String[] cells, int[] widths, boolean bold) {
        List<List<String>> wrapped = new ArrayList<>();
        style(9, NAVY, bold);
        for (int i = 0; i < cells.length; i++) wrapped.add(wrap(cells[i], widths[i] - 2 * PAD));
        return wrapped;
    }

    private static int rowLines(List<List<String>> cells) {
        int max = 1;
        for (List<String> cell : cells) max = Math.max(max, cell.size());
        return max;
    }

    private void drawRow(List<List<String>> cells, int[] widths, int offset, int lines,
                         int background, int ink, boolean bold) {
        int height = lines * LINE + 2 * PAD;
        rect(LEFT, y, RIGHT, y + height, background);
        int x = LEFT;
        style(9, ink, bold);
        for (int i = 0; i < cells.size(); i++) {
            List<String> cell = cells.get(i);
            paint.setTextAlign(i == 0 ? Paint.Align.LEFT : Paint.Align.RIGHT);
            for (int line = offset; line < Math.min(cell.size(), offset + lines); line++) {
                canvas.drawText(cell.get(line), i == 0 ? x + PAD : x + widths[i] - PAD,
                        y + PAD + 9 + (line - offset) * LINE, paint);
            }
            x += widths[i];
        }
        paint.setTextAlign(Paint.Align.LEFT);
        y += height;
    }

    private List<String> wrap(String value, int width) {
        List<String> lines = new ArrayList<>();
        String rest = value.replaceAll("\\s+", " ").trim();
        while (!rest.isEmpty()) {
            int count = paint.breakText(rest, true, width, null);
            if (count < rest.length()) {
                int blank = rest.lastIndexOf(' ', count);
                if (blank > 0) count = blank;
                else if (count > 0 && Character.isHighSurrogate(rest.charAt(count - 1))) count--;
            }
            if (count == 0) count = Character.charCount(rest.codePointAt(0));
            lines.add(rest.substring(0, count));
            rest = rest.substring(count).trim();
        }
        return lines;
    }

    private void paragraph(String value, int color) {
        style(10, color, false);
        for (String line : wrap(value, CONTENT)) {
            ensureSpace(LINE + 4);
            text(line, LEFT, y + 10, 10, color, false);
            y += LINE;
        }
        y += 4;
    }

    private void ensureSpace(int points) {
        if (y + points > BOTTOM) nextPage();
    }

    private void nextPage() {
        if (page != null) finishPage();
        page = document.startPage(new PdfDocument.PageInfo.Builder(WIDTH, HEIGHT, ++pageNumber).create());
        canvas = page.getCanvas();
        rect(LEFT, 29, LEFT + 6, 48, YELLOW);
        text("RentMor", LEFT + 13, 44, 16, NAVY, true);
        y = 63;
    }

    private void finishPage() {
        rect(LEFT, 805, RIGHT, 806, PALE);
        text("RentMor  /  Statystyki najmu", LEFT, 820, 9, MUTED, false);
        style(9, MUTED, false);
        paint.setTextAlign(Paint.Align.RIGHT);
        canvas.drawText("Strona " + pageNumber, RIGHT, 820, paint);
        paint.setTextAlign(Paint.Align.LEFT);
        document.finishPage(page);
        page = null;
    }

    private void style(float size, int color, boolean bold) {
        paint.setTextSize(size);
        paint.setColor(color);
        paint.setTypeface(bold ? Typeface.DEFAULT_BOLD : Typeface.DEFAULT);
    }

    private void text(String value, int x, int baseline, float size, int color, boolean bold) {
        style(size, color, bold);
        canvas.drawText(value, x, baseline, paint);
    }

    private void rect(int left, int top, int right, int bottom, int color) {
        paint.setColor(color);
        canvas.drawRect(left, top, right, bottom, paint);
    }
}
