package pl.rentmor.protokol;

import android.app.Activity;
import android.widget.Button;
import java.util.concurrent.atomic.AtomicInteger;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;
import static org.junit.Assert.*;

@RunWith(RobolectricTestRunner.class)
@Config(sdk=34)
public class OfferPublishSingleFlightTest {
    @Test public void duplicateClickCannotStartSecondOperationWhilePublishing() {
        Activity activity=Robolectric.buildActivity(Activity.class).setup().get();
        Button publish=new Button(activity);
        AtomicInteger operations=new AtomicInteger();
        publish.setOnClickListener(v->{
            if(MainActivity.tryStartOfferPublish(v))operations.incrementAndGet();
        });
        try {
            publish.performClick();
            assertFalse(publish.isEnabled());
            // Exercise the guard even if a click was already queued before disabling.
            publish.performClick();
            assertFalse(MainActivity.tryStartOfferPublish(publish));
            assertEquals(1,operations.get());
            // On failure the actual callback enables the button; a corrected draft can be submitted.
            publish.setEnabled(true);
            publish.performClick();
            assertEquals(2,operations.get());
            assertFalse(publish.isEnabled());
        } finally { activity.finish(); }
    }
}
