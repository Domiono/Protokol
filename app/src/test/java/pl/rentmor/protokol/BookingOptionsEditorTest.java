package pl.rentmor.protokol;

import android.app.Activity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import org.json.JSONArray;
import org.json.JSONObject;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertTrue;

@RunWith(RobolectricTestRunner.class)
@Config(sdk=34)
public class BookingOptionsEditorTest {
    private View find(View view, String text) {
        if (view instanceof TextView && text.contentEquals(((TextView)view).getText())) return view;
        if (view instanceof ViewGroup) {
            ViewGroup group = (ViewGroup)view;
            for (int i = 0; i < group.getChildCount(); i++) {
                View result = find(group.getChildAt(i), text);
                if (result != null) return result;
            }
        }
        return null;
    }

    @Test public void existingPriceCanBeChangedAndRestoredFromDraft() throws Exception {
        Activity activity = Robolectric.buildActivity(Activity.class).setup().get();
        LinearLayout form = new LinearLayout(activity);
        JSONObject option = new JSONObject().put("id","odkurzacz").put("label","Odkurzacz w zestawie")
                .put("mode","bundle").put("amount",100).put("vacuum",true);
        JSONObject product = new JSONObject().put("booking_options_revision","revision")
                .put("booking_options",new JSONArray().put(option));
        BookingOptionsEditor editor = new BookingOptionsEditor(activity, form, product);
        int[] changed = {0};
        editor.setOnChange(() -> changed[0]++);
        ((EditText)find(form, "100")).setText("120,50");
        assertTrue(changed[0] > 0);
        find(form, "Dodaj opcję").performClick();
        assertEquals(2, editor.snapshot().getJSONArray("booking_options").length());

        LinearLayout restoredForm = new LinearLayout(activity);
        BookingOptionsEditor restored = new BookingOptionsEditor(activity, restoredForm, product);
        restored.restore(editor.snapshot());
        JSONObject saved = restored.snapshot();
        assertEquals("revision", saved.getString("booking_options_revision"));
        JSONObject savedOption = saved.getJSONArray("booking_options").getJSONObject(0);
        assertEquals("odkurzacz", savedOption.getString("id"));
        assertEquals("120,50", savedOption.getString("amount"));
        assertTrue(savedOption.getBoolean("vacuum"));
        find(restoredForm, "Usuń dodatek").performClick();
        find(restoredForm, "Usuń dodatek").performClick();
        assertEquals(0, restored.snapshot().getJSONArray("booking_options").length());
        activity.finish();
    }
}
