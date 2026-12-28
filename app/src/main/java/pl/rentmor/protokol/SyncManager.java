package pl.rentmor.protokol;

import android.content.*;
import org.json.*;
import java.net.*;
import java.io.*;

public class SyncManager {
    private static final String API="https://rentmor.pl/protocol_sync.php";
    private final Context context; private final LocalStore store;
    public SyncManager(Context c, LocalStore s){context=c;store=s;}
    private String cookie(){return SecurePrefs.get(context,"cookie","");}
    private JSONObject request(String method, JSONObject body) throws Exception {
        return request(API,method,body);
    }
    // Only read-only requests may be repeated. Never blindly replay writes: a POST
    // could have reached the server even when its HTTP response failed.
    static boolean shouldRetryRead(String method,int status,int attempt,int maxAttempts) {
        return "GET".equals(method) && attempt < maxAttempts &&
            (status==500 || status==502 || status==503 || status==504);
    }
    // Package-private for local HTTP integration tests; never expose the session cookie.
    JSONObject request(String endpoint,String method,JSONObject body) throws Exception {
        String ck=cookie();
        if(ck.isEmpty())throw new IOException("Brak aktywacji urządzenia. Otwórz aktywację online.");
        int maxAttempts=("GET".equals(method) && body==null)?3:1;
        for(int attempt=1;attempt<=maxAttempts;attempt++) {
            HttpURLConnection c=(HttpURLConnection)new URL(endpoint).openConnection();
            int code=0;
            try{
                c.setInstanceFollowRedirects(false);
                c.setRequestMethod(method);c.setConnectTimeout(12000);c.setReadTimeout(20000);
                c.setRequestProperty("Accept","application/json");
                c.setRequestProperty("Cookie",ck);
                if(body!=null){
                    c.setDoOutput(true);
                    c.setRequestProperty("Content-Type","application/json; charset=utf-8");
                    c.setRequestProperty("X-RentMor-Sync","1");
                    try(OutputStream o=c.getOutputStream()){o.write(body.toString().getBytes("UTF-8"));}
                }
                code=c.getResponseCode();
                if(code>=300&&code<400)
                    throw new IOException("Serwer przekierował synchronizację (HTTP "+code+"). Sprawdź połączenie z RentMor.pl i ponów synchronizację.");
                InputStream in=code>=200&&code<300?c.getInputStream():c.getErrorStream();
                if(in==null)throw new IOException("Serwer RentMor.pl nie zwrócił danych (HTTP "+code+").");
                ByteArrayOutputStream out=new ByteArrayOutputStream();
                try(InputStream stream=in){
                    byte[] bytes=new byte[8192];int count;
                    while((count=stream.read(bytes))!=-1)out.write(bytes,0,count);
                }
                return decodeResponse(code,c.getContentType(),out.toString("UTF-8"));
            }catch(IOException e){
                if(!shouldRetryRead(method,code,attempt,maxAttempts))throw e;
            }finally{c.disconnect();}
            // A short delay gives transient PHP/hosting failures time to recover.
            try{Thread.sleep(attempt==1?700L:1500L);}
            catch(InterruptedException e){
                Thread.currentThread().interrupt();
                throw new IOException("Przerwano synchronizację.",e);
            }
        }
        throw new IOException("Nie udało się zsynchronizować danych.");
    }
    /** Readable, privacy-safe errors: never show a server HTML page or an activation cookie. */
    static JSONObject decodeResponse(int code,String contentType,String payload) throws IOException {
        if(code>=300&&code<400)
            throw new IOException("Serwer przekierował synchronizację (HTTP "+code+"). Sprawdź połączenie z RentMor.pl i spróbuj ponownie.");
        String raw=payload==null?"":payload.trim();
        if(raw.isEmpty())throw new IOException("Serwer RentMor.pl zwrócił pustą odpowiedź (HTTP "+code+").");
        JSONObject result;
        try{result=new JSONObject(raw);}
        catch(JSONException wrongFormat){
            boolean html=raw.startsWith("<")||(contentType!=null&&
                contentType.toLowerCase(java.util.Locale.ROOT).contains("text/html"));
            throw new IOException(html?
                "Serwer RentMor.pl zwrócił stronę HTML zamiast danych synchronizacji (HTTP "+code+"). Spróbuj ponownie; jeśli błąd wraca, sprawdź hosting.":
                "Serwer RentMor.pl zwrócił nieprawidłowe dane (HTTP "+code+"). Spróbuj ponownie.",wrongFormat);
        }
        if(code<200||code>=300)throw new IOException(result.optString("error","Błąd serwera "+code));
        if(!result.optBoolean("ok",false))throw new IOException(result.optString("error","Serwer nie potwierdził synchronizacji."));
        return result;
    }
    public JSONObject fetchAiKnowledge(String audience) throws Exception {
        checkAiAudience(audience);
        return requireAiAdmin(request(API+"?view=ai_knowledge&audience="+audience,"GET",null));
    }
    public JSONObject saveAiKnowledge(String audience,String text,String revision) throws Exception {
        checkAiAudience(audience);
        JSONObject body=new JSONObject();body.put("audience",audience);body.put("text",text);body.put("revision",revision);
        return requireAiAdmin(request(API+"?view=ai_knowledge","POST",body));
    }
    public JSONObject fetchAiKnowledge(String audience,String equipment) throws Exception {
        if(equipment.isEmpty())return fetchAiKnowledge(audience);
        checkAiAudience(audience);
        return requireAiAdmin(request(API+"?view=ai_knowledge&audience="+audience+"&equipment="+java.net.URLEncoder.encode(equipment,"UTF-8"),"GET",null));
    }
    public JSONObject saveAiKnowledge(String audience,String equipment,String text,String revision) throws Exception {
        if(equipment.isEmpty())return saveAiKnowledge(audience,text,revision);
        checkAiAudience(audience);
        JSONObject body=new JSONObject();body.put("audience",audience);body.put("equipment",equipment);body.put("text",text);body.put("revision",revision);
        return requireAiAdmin(request(API+"?view=ai_knowledge","POST",body));
    }
    private static void checkAiAudience(String audience){
        if(!"public".equals(audience)&&!"private".equals(audience))throw new IllegalArgumentException("Nieprawidłowy rodzaj wiedzy.");
    }
    static JSONObject requireAiAdmin(JSONObject response){
        if(!"admin".equals(response.optString("role")))throw new SecurityException("Wiedza AI jest dostępna tylko dla administratora.");
        return response;
    }
    /** Only the logged-in administrator can view their own Firebase registration health. */
    public JSONObject fetchPushStatus() throws Exception {
        return request(API+"?view=push_status","GET",null);
    }
    public JSONObject updatePushToken(String token,boolean enabled) throws Exception {
        if(token==null)throw new IllegalArgumentException("Token is missing");
        JSONObject data=new JSONObject();data.put("token",token);data.put("enabled",enabled);
        return request(API+"?view=push_token","POST",data);
    }
    public JSONObject decideMortii(String id,String action,String total,String revision) throws Exception {
        JSONObject body=new JSONObject();body.put("id",id);body.put("action",action);body.put("total",total);body.put("catalogue_revision",revision);
        JSONObject response=request(API+"?view=mortii","POST",body);
        if(!response.optBoolean("ok",false))throw new IOException(response.optString("error","Nie potwierdzono rezerwacji. Odśwież zgłoszenia."));
        return response;
    }
    public JSONArray fetchMessages() throws Exception {
        JSONObject response=request(API+"?view=messages","GET",null);
        if(!"admin".equals(response.optString("role")))
            throw new SecurityException("Brak uprawnień do odczytu wiadomości.");
        JSONArray items=response.optJSONArray("messages");
        if(items==null)throw new IOException("Brak poprawnej listy wiadomości.");
        return items;
    }
    /** Admin-only notes: fetch remote revisions before applying queued local mutations. */
    public synchronized int syncNotebook(NotebookStore notebook) throws Exception {
        // Send stable UUID operations first: if an earlier POST succeeded but its
        // acknowledgement was lost, the server can safely acknowledge the replay.
        // Reading remote changes first would incorrectly mark that case as a conflict.
        JSONArray ops=notebook.pending();
        if(ops.length()>0){
            JSONObject body=new JSONObject();body.put("operations",ops);
            JSONObject response=request(API+"?view=notebook","POST",body);
            JSONArray results=response.optJSONArray("results");
            if(results==null)throw new IOException("Serwer nie potwierdził zmian notatnika.");
            notebook.acknowledgements(ops,results);
        }
        JSONObject refreshed=request(API+"?view=notebook","GET",null);
        if(!"admin".equals(refreshed.optString("role")))throw new SecurityException("Notatnik można synchronizować tylko jako administrator.");
        JSONArray updated=refreshed.optJSONArray("notes");
        if(updated==null)throw new IOException("Serwer nie zwrócił aktualnego notatnika.");
        notebook.mergeRemote(updated);
        return notebook.conflicts();
    }
    /** The server may have committed later operations even when an earlier one failed. */
    static void applyAcknowledgements(LocalStore store,JSONArray pending,JSONArray results) throws Exception {
        java.util.HashSet<String> submitted=new java.util.HashSet<>();
        java.util.HashSet<String> acknowledged=new java.util.HashSet<>();
        for(int i=0;i<pending.length();i++)submitted.add(pending.getJSONObject(i).optString("op_id"));
        String error=null;int failures=0;
        for(int i=0;i<results.length();i++){
            JSONObject item=results.getJSONObject(i);
            String id=item.optString("op_id");
            if(!submitted.contains(id)||!acknowledged.add(id))continue;
            if(item.optBoolean("ok"))store.clearQueueItem(id);
            else {
                // A rejected content draft must not poison unrelated future synchronizations.
                // Its local form draft remains available; unknown/network outcomes stay queued.
                if(item.optBoolean("permanent"))for(int j=0;j<pending.length();j++){
                    JSONObject op=pending.getJSONObject(j);
                    if(id.equals(op.optString("op_id"))&&"product_save".equals(op.optString("action"))&&op.has("offer_content"))store.clearQueueItem(id);
                }
                failures++;
                if(error==null)error=item.optString("error","Nie udało się zsynchronizować operacji");
            }
        }
        if(acknowledged.size()!=submitted.size())
            throw new IOException("Serwer nie potwierdził wszystkich operacji. Ponów synchronizację.");
        if(failures>0)
            throw new IOException(error+(failures>1?" (Nieudanych operacji: "+failures+")":""));
    }
    public synchronized JSONObject fetchReservationForRecovery(String id) throws Exception {
        JSONObject response=request("GET",null);
        if(!"admin".equals(response.optString("role")))throw new SecurityException("Wymagany administrator.");
        JSONArray bookings=response.getJSONArray("reservations");
        for(int i=0;i<bookings.length();i++)if(id.equals(bookings.getJSONObject(i).optString("id")))
            return bookings.getJSONObject(i);
        throw new IOException("Nie znaleziono rezerwacji na serwerze. Niczego nie zmieniono.");
    }
    public synchronized JSONObject sync() throws Exception {
        JSONArray pending=store.queued();
        IOException rejected=null;
        if(pending.length()>0){
            boolean multi=false,bookingOptions=false;
            for(int i=0;i<pending.length();i++){
                JSONObject op=pending.optJSONObject(i);
                multi|=RentalItems.hasExtras(op);
                bookingOptions|=op!=null&&op.has("booking_options");
            }
            if(multi||bookingOptions){
                JSONObject capabilities=request("GET",null);
                if(multi&&!capabilities.optBoolean("multi_equipment_reservations"))
                    throw new IOException("Serwer nie obsługuje jeszcze rezerwacji wielu sprzętów. Zapis pozostaje w telefonie.");
                if(bookingOptions&&!capabilities.optBoolean("booking_options_editor"))
                    throw new IOException("Serwer nie obsługuje jeszcze dodatków do oferty. Zapis pozostaje w telefonie.");
            }
            JSONObject body=new JSONObject(); JSONArray ops=new JSONArray();
            for(int i=0;i<pending.length();i++) ops.put(pending.getJSONObject(i));
            body.put("operations",ops);
            JSONObject response=request("POST",body);JSONArray results=response.optJSONArray("results");
            if(results==null)throw new IOException("Serwer nie potwierdził zapisania operacji. Ponów synchronizację.");
            try{applyAcknowledgements(store,pending,results);}catch(IOException ex){rejected=ex;}
        }
        JSONObject server=request("GET",null);
        context.getSharedPreferences("rentmor",0).edit().putBoolean("multi_equipment_reservations",server.optBoolean("multi_equipment_reservations")).apply();
        store.replaceServerProtocols(server.optJSONArray("protocols")==null?new JSONArray():server.optJSONArray("protocols"));
        store.replaceServerCustomers(server.optJSONArray("customers")==null?new JSONArray():server.optJSONArray("customers"));
        store.replaceServerReservations(server.optJSONArray("reservations")==null?new JSONArray():server.optJSONArray("reservations"));
        store.replaceServerExpenses(server.optJSONArray("expenses")==null?new JSONArray():server.optJSONArray("expenses"));
        if(server.has("assets"))store.replaceAssets(server.getJSONArray("assets"));
        ReservationsWidgetProvider.refresh(context);
        store.setEquipment(server.optJSONArray("equipment")==null?new JSONArray():server.optJSONArray("equipment"));
        SecurePrefs.put(context,"site_products",server.optJSONArray("site_products")==null?"[]":server.optJSONArray("site_products").toString());
        SecurePrefs.put(context,"site_stats",server.optJSONObject("site_stats")==null?"{}":server.optJSONObject("site_stats").toString());
        context.getSharedPreferences("rentmor",0).edit().putString("role",server.optString("role")).apply();
        if(!"admin".equals(server.optString("role")))store.clearMessages();
        PushRegistrar.refresh(context);
        if(rejected!=null)throw rejected;
        return server;
    }
}

