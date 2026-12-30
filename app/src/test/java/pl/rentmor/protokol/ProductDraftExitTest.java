package pl.rentmor.protokol;

import android.app.Activity;
import android.app.AlertDialog;
import android.os.Looper;
import android.widget.EditText;
import java.time.Duration;
import java.util.concurrent.atomic.AtomicInteger;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.Shadows;
import org.robolectric.annotation.Config;
import org.robolectric.shadows.ShadowAlertDialog;
import static org.junit.Assert.*;

@RunWith(RobolectricTestRunner.class)
@Config(sdk=34)
public class ProductDraftExitTest {
    @Test public void stayingPreservesDraftAndDiscardStopsPendingAutosave() throws Exception {
        Activity activity=Robolectric.buildActivity(Activity.class).setup().get();
        ProductCameraStore drafts=new ProductCameraStore(activity);
        drafts.clearDraft();
        EditText name=new EditText(activity);
        AtomicInteger exits=new AtomicInteger();
        FormAutosave saver=new FormAutosave(()->{
            try { drafts.saveDraft(name.getText().toString()); }
            catch(java.io.IOException ex) { throw new AssertionError(ex); }
        });
        saver.watch(name);
        Runnable discard=()->{saver.stop();drafts.clearDraft();exits.incrementAndGet();};
        try {
            name.setText("Test offer");
            saver.flush();
            assertTrue(drafts.draftFile().isFile());
            name.setText("Updated test offer");
            MainActivity.confirmProductDraftDiscard(activity,discard);
            assertEquals(0,exits.get());
            assertTrue(drafts.draftFile().isFile());
            ShadowAlertDialog.getLatestAlertDialog().getButton(AlertDialog.BUTTON_NEGATIVE).performClick();
            Shadows.shadowOf(Looper.getMainLooper()).idleFor(Duration.ofMillis(1300));
            assertEquals(0,exits.get());
            assertEquals("Updated test offer",new String(java.nio.file.Files.readAllBytes(
                drafts.draftFile().toPath()),java.nio.charset.StandardCharsets.UTF_8));
            // Closing the confirmation with Back must not discard the form either.
            MainActivity.confirmProductDraftDiscard(activity,discard);
            ShadowAlertDialog.getLatestAlertDialog().cancel();
            Shadows.shadowOf(Looper.getMainLooper()).idle();
            assertEquals(0,exits.get());
            assertTrue(drafts.draftFile().isFile());
            name.setText("Pending change");
            MainActivity.confirmProductDraftDiscard(activity,discard);
            ShadowAlertDialog.getLatestAlertDialog().getButton(AlertDialog.BUTTON_POSITIVE).performClick();
            Shadows.shadowOf(Looper.getMainLooper()).idleFor(Duration.ofMillis(1300));
            assertEquals(1,exits.get());
            assertFalse("A pending autosave must not recreate a discarded draft",drafts.draftFile().exists());
        } finally {
            saver.stop();
            drafts.clearDraft();
            activity.finish();
        }
    }
}
