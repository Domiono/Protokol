package pl.rentmor.protokol;

import android.app.Activity;
import android.app.AlertDialog;
import android.os.Looper;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.Spinner;
import android.widget.TextView;

import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;

import java.time.YearMonth;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;

import static org.junit.Assert.*;
import static org.robolectric.Shadows.shadowOf;

@RunWith(RobolectricTestRunner.class)
@Config(sdk = 34)
public class RentalReportPeriodDialogTest {
    @Test public void currentMonthCanBeClearedAndNonAdjacentMonthsCanBeExported() {
        Activity activity = Robolectric.buildActivity(Activity.class).setup().get();
        List<YearMonth> saved = new ArrayList<>();
        AlertDialog dialog = RentalReportPeriodDialog.show(activity, Arrays.asList(2026, 2025),
                YearMonth.of(2026, 12), saved::addAll);
        View view = dialog.getWindow().getDecorView();
        Button download = dialog.getButton(AlertDialog.BUTTON_POSITIVE);

        assertTrue(((CheckBox) find(view, "grudzień")).isChecked());
        find(view, "grudzień").performClick();
        assertFalse(download.isEnabled());
        find(view, "styczeń").performClick();
        find(view, "marzec").performClick();
        assertTrue(download.isEnabled());
        download.performClick();
        shadowOf(Looper.getMainLooper()).idle();
        assertEquals(Arrays.asList(YearMonth.of(2026, 1), YearMonth.of(2026, 3)), saved);
    }

    @Test public void selectsAllTwelveMonthsAndKeepsSelectionWhenChangingYear() {
        Activity activity = Robolectric.buildActivity(Activity.class).setup().get();
        List<YearMonth> saved = new ArrayList<>();
        AlertDialog dialog = RentalReportPeriodDialog.show(activity, Arrays.asList(2026, 2025),
                YearMonth.of(2026, 12), saved::addAll);
        View view = dialog.getWindow().getDecorView();
        find(view, "Zaznacz cały rok").performClick();
        Spinner year = (Spinner) findDescription(view, "Rok raportu");
        year.setSelection(1);
        int size = View.MeasureSpec.makeMeasureSpec(640, View.MeasureSpec.EXACTLY);
        view.measure(size, size);
        view.layout(0, 0, 640, 640);
        shadowOf(Looper.getMainLooper()).idle();
        assertFalse(((CheckBox) find(view, "listopad")).isChecked());
        find(view, "listopad").performClick();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).performClick();
        shadowOf(Looper.getMainLooper()).idle();

        assertEquals(13, saved.size());
        assertEquals(YearMonth.of(2025, 11), saved.get(0));
        assertEquals(YearMonth.of(2026, 1), saved.get(1));
        assertEquals(YearMonth.of(2026, 12), saved.get(12));
    }

    private static View find(View view, String text) {
        return find(view, v -> v instanceof TextView && text.contentEquals(((TextView) v).getText()));
    }

    private static View findDescription(View view, String text) {
        return find(view, v -> v.getContentDescription() != null
                && text.contentEquals(v.getContentDescription()));
    }

    private static View find(View view, java.util.function.Predicate<View> matches) {
        if (matches.test(view)) return view;
        if (view instanceof ViewGroup) {
            ViewGroup group = (ViewGroup) view;
            for (int i = 0; i < group.getChildCount(); i++) {
                View found = find(group.getChildAt(i), matches);
                if (found != null) return found;
            }
        }
        return null;
    }
}
