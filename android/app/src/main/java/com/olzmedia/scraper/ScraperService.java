package com.olzmedia.scraper;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.content.pm.ServiceInfo;
import android.net.wifi.WifiManager;
import android.os.Build;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.IBinder;
import android.os.Looper;
import android.os.PowerManager;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * Servicio que sigue vivo con la pantalla apagada (notificación fija). Cada 20–30 s le pregunta
 * al plugin si hay búsquedas, las hace con {@link MapsScraper} y manda los negocios a WordPress.
 */
public class ScraperService extends Service implements MapsScraper.Listener {

    static final String ACTION_STOP = "com.olzmedia.scraper.STOP";
    private static final String CHANNEL = "olz_scraper";
    private static final int NOTIF_ID = 7;

    static volatile ScraperService instance;

    private final Handler main = new Handler(Looper.getMainLooper());
    private HandlerThread netThread;
    private Handler net;
    private PowerManager.WakeLock wake;
    private WifiManager.WifiLock wifi;
    MapsScraper scraper;

    // Trabajo actual (lo asigna el plugin)
    private volatile String jobId = "";
    private volatile String jobKind = "";
    private volatile int jobProgress = 0;
    private volatile String pendingResult = "";
    private volatile String pendingMessage = "";
    private volatile int pollSeconds = 20;
    private volatile int errors = 0;
    private String appVersion = "";
    private final Runnable pollTask = this::poll;
    private final java.util.List<JSONObject> enrichResults = java.util.Collections.synchronizedList(new java.util.ArrayList<>());
    private volatile String enrichJobId = "";
    /** Cuándo llegó el trabajo actual (para detectar uno que nunca arrancó). */
    private volatile long jobAt = 0;
    static final String ACTION_KEEPALIVE = "com.olzmedia.scraper.KEEPALIVE";

    static void start(Context c) {
        Intent i = new Intent(c, ScraperService.class);
        if (Build.VERSION.SDK_INT >= 26) {
            c.startForegroundService(i);
        } else {
            c.startService(i);
        }
    }

    @Override
    public void onCreate() {
        super.onCreate();
        instance = this;
        try {
            PackageInfo pi = getPackageManager().getPackageInfo(getPackageName(), 0);
            appVersion = pi.versionName;
        } catch (Exception ignored) {
            appVersion = "?";
        }
        startInForeground("Conectando con tu web…");
        PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
        wake = pm.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "olz:scraper");
        wake.setReferenceCounted(false);
        wake.acquire();
        WifiManager wm = (WifiManager) getApplicationContext().getSystemService(WIFI_SERVICE);
        if (wm != null) {
            wifi = wm.createWifiLock(WifiManager.WIFI_MODE_FULL_HIGH_PERF, "olz:scraper");
            wifi.setReferenceCounted(false);
            wifi.acquire();
        }
        scraper = new MapsScraper(this);
        netThread = new HandlerThread("olz-net");
        netThread.start();
        net = new Handler(netThread.getLooper());
        Live.status = "Conectando";
        Live.log("Servicio iniciado (app " + appVersion + ")");
        scheduleKeepAlive(this);
        schedulePoll(0);
    }

    /**
     * Cada 15 minutos Android despierta a la app: si el sistema (Xiaomi, Samsung…) cerró el servicio,
     * vuelve a arrancar solo.
     */
    static void scheduleKeepAlive(Context c) {
        try {
            android.app.AlarmManager am = (android.app.AlarmManager) c.getSystemService(ALARM_SERVICE);
            if (am == null) {
                return;
            }
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0);
            PendingIntent pi = PendingIntent.getBroadcast(c, 77, new Intent(c, BootReceiver.class).setAction(ACTION_KEEPALIVE), flags);
            am.setInexactRepeating(android.app.AlarmManager.ELAPSED_REALTIME_WAKEUP,
                    android.os.SystemClock.elapsedRealtime() + 15 * 60_000L, 15 * 60_000L, pi);
        } catch (Exception ignored) {
            // Sin alarma: igual sigue con START_STICKY.
        }
    }

    /**
     * Vigilante: si la tanda no avanza (el navegador se trabó) o nunca arrancó, se cierra como error
     * y WordPress manda la siguiente. Así el teléfono nunca se queda quieto toda la noche.
     */
    private void watchdog() {
        long now = System.currentTimeMillis();
        MapsScraper sc = scraper;
        if (sc == null || jobId.isEmpty() || !pendingResult.isEmpty()) {
            return;
        }
        if (sc.isRunning()) {
            if (Live.lastBeat > 0 && now - Live.lastBeat > 5 * 60_000L && !Live.captcha) {
                Live.log("La búsqueda no avanza hace 5 minutos: se reinicia");
                main.post(() -> sc.abort("El navegador se trabó; se reintenta"));
            }
        } else if (jobAt > 0 && now - jobAt > 3 * 60_000L && enrichResults.isEmpty() && !"sync".equals(jobKind)) {
            Live.log("La tanda no arrancó; se avisa a WordPress");
            pendingMessage = "La tanda no arrancó";
            pendingResult = "error";
        }
    }

    private void schedulePoll(long delayMs) {
        Handler n = net;
        if (n != null && instance == this) {
            n.removeCallbacks(pollTask);
            n.postDelayed(pollTask, delayMs);
        }
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null && ACTION_STOP.equals(intent.getAction())) {
            Prefs.setEnabled(this, false);
            cancelKeepAlive(this);
            stopSelf();
            return START_NOT_STICKY;
        }
        return START_STICKY;
    }

    @Override
    public void onDestroy() {
        instance = null;
        Live.status = "Detenido";
        Live.detail = "";
        Live.working = false;
        Live.connected = false;
        Live.log("Servicio detenido");
        if (scraper != null) {
            scraper.stop();
            scraper.web.destroy();
        }
        if (netThread != null) {
            netThread.quitSafely();
        }
        if (wake != null && wake.isHeld()) {
            wake.release();
        }
        if (wifi != null && wifi.isHeld()) {
            wifi.release();
        }
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    // ---------- Conversación con el plugin (hilo de red) ----------

    private void poll() {
        if (instance != this) {
            return;
        }
        try {
            watchdog();
        } catch (Exception ignored) {
            // El vigilante nunca debe frenar la consulta.
        }
        try {
            flushQueue();
            flushEnrich();
            JSONObject body = new JSONObject();
            boolean working = scraper != null && scraper.isRunning();
            boolean hasResult = !pendingResult.isEmpty() && enrichResults.isEmpty();
            boolean searchOn = Prefs.searchOn(this);
            if (!searchOn && working) {
                main.post(() -> scraper.stop());
            }
            body.put("ready", searchOn && !working && !hasResult && jobId.isEmpty());
            body.put("alert_seq", Prefs.alertSeq(this));
            if (!jobId.isEmpty()) {
                body.put("id", jobId);
                body.put("progress", jobProgress);
                if (hasResult) {
                    body.put("result", pendingResult);
                }
            }
            body.put("found", Live.foundJob);
            body.put("status", statusLine());
            body.put("app", appVersion);
            final boolean sendUnblock = Live.unblocked;
            if (sendUnblock) {
                body.put("unblocked", true);
            }
            JSONObject r = Api.post(this, "control", body, 30000);
            errors = 0;
            Live.connected = true;
            if (sendUnblock) {
                Live.unblocked = false;
                Live.log("Verificación resuelta: se sigue buscando");
            }
            if (hasResult) {
                Live.log("Resultado enviado: " + pendingResult);
                pendingResult = "";
                pendingMessage = "";
                jobId = "";
                jobKind = "";
                jobProgress = 0;
            }
            if (r.has("today")) {
                Live.todayCount = r.optInt("today", -1);
            }
            if (r.has("unread")) {
                Live.unread = r.optInt("unread", 0);
            }
            JSONArray alerts = r.optJSONArray("alerts");
            for (int i = 0; alerts != null && i < alerts.length(); i++) {
                JSONObject a = alerts.optJSONObject(i);
                if (a != null) {
                    showAlert(a);
                }
            }
            if (r.has("alert_seq")) {
                Prefs.setAlertSeq(this, Math.max(0, r.optInt("alert_seq", 0)));
            }
            pollSeconds = Math.max(10, Math.min(120, r.optInt("poll", 20)));
            String stop = r.optString("stop", "");
            if (!stop.isEmpty() && !"null".equals(stop) && stop.equals(jobId)) {
                Live.log("WordPress pidió detener");
                main.post(() -> scraper.stop());
            }
            JSONObject cmd = r.optJSONObject("command");
            if (cmd != null) {
                handleCommand(cmd);
            } else if (!working && jobId.isEmpty() && !Prefs.searchOn(this)) {
                Live.status = "Búsqueda en pausa";
                Live.detail = "Los avisos de clientes siguen activos.";
                Live.working = false;
                updateNotification("Búsqueda en pausa · avisos activos");
            } else if (!working && jobId.isEmpty()) {
                Live.status = "En espera";
                Live.detail = "Sin búsquedas pendientes. Crea una campaña con la fuente «Teléfono Android».";
                Live.working = false;
                updateNotification("En espera de campañas");
            }
        } catch (Api.ApiException e) {
            onNetError(e.code == 401 ? "La clave no es válida: genera otra en WordPress → Teléfono" : e.code == 403 ? "WordPress rechazó la conexión: " + e.getMessage() : e.getMessage());
        } catch (Exception e) {
            onNetError("Sin conexión con la web (" + e.getClass().getSimpleName() + ")");
        } catch (Throwable t) {
            Live.log("Error inesperado: " + t.getClass().getSimpleName() + "; se sigue");
        }
        schedulePoll((scraper != null && scraper.isRunning() ? Math.min(pollSeconds, 20) : pollSeconds) * 1000L);
    }

    static void cancelKeepAlive(Context c) {
        try {
            android.app.AlarmManager am = (android.app.AlarmManager) c.getSystemService(ALARM_SERVICE);
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0);
            if (am != null) {
                am.cancel(PendingIntent.getBroadcast(c, 77, new Intent(c, BootReceiver.class).setAction(ACTION_KEEPALIVE), flags));
            }
        } catch (Exception ignored) {
            // Nada que cancelar.
        }
    }

    private void onNetError(String msg) {
        errors++;
        Live.connected = false;
        if (errors == 1 || errors % 10 == 0) {
            Live.log(msg);
        }
        if (scraper == null || !scraper.isRunning()) {
            Live.status = "Sin conexión";
            Live.detail = msg;
            updateNotification(msg);
        }
        pollSeconds = Math.min(120, 20 + errors * 10);
    }

    /** El usuario resolvió el captcha en la app. */
    void unblock() {
        Live.captcha = false;
        Live.unblocked = true;
        Live.status = "En espera";
        Live.detail = "Verificación resuelta";
        updateNotification("Verificación resuelta: sigue buscando");
        schedulePoll(300);
    }

    private void handleCommand(JSONObject cmd) throws JSONException {
        String id = cmd.getString("id");
        String kind = cmd.optString("kind");
        jobAt = System.currentTimeMillis();
        Live.beat();
        jobId = id;
        jobKind = kind;
        jobProgress = 0;
        if ("sync".equals(kind)) {
            Live.log("WordPress pidió mandar lo pendiente");
            flushQueue();
            pendingResult = "done";
            schedulePoll(500);
            return;
        }
        if ("enrich".equals(kind) && cmd.optJSONObject("params") != null) {
            final JSONObject ep = cmd.getJSONObject("params");
            enrichJobId = id;
            enrichResults.clear();
            Live.status = "Buscando correos";
            Live.working = true;
            Live.foundJob = 0;
            Live.log("Nueva tanda: buscar en Google el correo de " + ep.optJSONArray("items").length() + " negocios");
            updateNotification("Buscando correos en Google");
            main.post(() -> {
                try {
                    scraper.startEnrich(ep, this);
                } catch (JSONException e) {
                    onFinish("error", "Tanda inválida");
                }
            });
            return;
        }
        if (!"search".equals(kind) || cmd.optJSONObject("params") == null) {
            pendingResult = "error";
            return;
        }
        final JSONObject params = cmd.getJSONObject("params");
        JSONArray items = params.optJSONArray("items");
        Live.status = "Buscando";
        Live.working = true;
        Live.foundJob = 0;
        Live.log("Nueva tanda: " + params.optString("name") + " (" + (items == null ? 0 : items.length()) + " puntos)");
        updateNotification("Buscando: " + params.optString("name"));
        main.post(() -> {
            try {
                scraper.start(params, this);
            } catch (JSONException e) {
                onFinish("error", "Tanda inválida");
            }
        });
    }

    private void flushQueue() {
        Queue q = Queue.get(this);
        int guard = 0;
        while (guard++ < 40) {
            Queue.Batch b = q.next(25);
            if (b.rows.isEmpty()) {
                return;
            }
            try {
                JSONObject body = new JSONObject();
                body.put("authorized", true);
                if (b.campaign > 0) {
                    body.put("campaign_id", b.campaign);
                }
                JSONArray rows = new JSONArray();
                for (JSONObject r : b.rows) {
                    rows.put(r);
                }
                body.put("rows", rows);
                JSONObject r = Api.post(this, "import", body, 60000);
                q.markSent(b.ids);
                int nuevos = r.optInt("nuevos");
                Live.foundToday += nuevos;
                Live.log("Enviados " + b.rows.size() + " a WordPress: " + nuevos + " nuevos, " + r.optInt("duplicados") + " ya estaban");
            } catch (Api.ApiException e) {
                if (e.permanent()) {
                    // WordPress no acepta este lote: se descarta para no trabar la cola.
                    q.markSent(b.ids);
                    Live.log("WordPress rechazó un lote (" + e.getMessage() + "); se descarta");
                } else {
                    Live.log("No se pudo enviar: " + e.getMessage() + ". Se reintenta luego.");
                    return;
                }
            } catch (Exception e) {
                Live.log("No se pudo enviar (" + e.getClass().getSimpleName() + "). Se reintenta luego.");
                return;
            }
        }
    }

    /** Manda a WordPress lo que se encontró en Google (antes de avisar que la tanda terminó). */
    private void flushEnrich() {
        if (enrichResults.isEmpty() || enrichJobId.isEmpty()) {
            return;
        }
        JSONArray arr = new JSONArray();
        java.util.List<JSONObject> copy;
        synchronized (enrichResults) {
            copy = new java.util.ArrayList<>(enrichResults);
        }
        for (JSONObject o : copy) {
            arr.put(o);
        }
        try {
            JSONObject body = new JSONObject();
            body.put("id", enrichJobId);
            body.put("results", arr);
            JSONObject r = Api.post(this, "enrich", body, 60000);
            Live.log("Resultados de Google enviados (" + r.optInt("recibidos") + ")");
            enrichResults.removeAll(copy);
        } catch (Api.ApiException e) {
            if (e.code == 409 || e.permanent()) {
                enrichResults.removeAll(copy);
                Live.log("WordPress no aceptó los resultados de Google: " + e.getMessage());
            } else {
                Live.log("No se pudieron enviar los resultados de Google; se reintenta.");
            }
        } catch (Exception e) {
            Live.log("No se pudieron enviar los resultados de Google; se reintenta.");
        }
    }

    @Override
    public void onEnrich(JSONObject result) {
        enrichResults.add(result);
        if (result.optJSONArray("organic") != null && result.optJSONArray("organic").toString().contains("@")) {
            Live.foundJob++;
        }
    }

    private String statusLine() {
        if (scraper != null && scraper.isRunning()) {
            String d = Live.detail == null ? "" : Live.detail;
            return (d.length() > 180 ? d.substring(0, 180) + "…" : d) + " · " + Live.foundJob + " nuevos";
        }
        int p = Queue.get(this).pending();
        return "En espera" + (p > 0 ? " · " + p + " por enviar" : "");
    }

    // ---------- Avisos del scraper (hilo principal) ----------

    @Override
    public boolean onRow(int campaignId, JSONObject row) {
        boolean isNew = Queue.get(this).add(campaignId, row);
        if (isNew) {
            updateNotification("Buscando · " + (Live.foundJob + 1) + " negocios nuevos");
        }
        return isNew;
    }

    @Override
    public void onProgress(int done, String status) {
        jobProgress = done;
        Live.log(status);
        net.post(this::flushQueue);
    }

    @Override
    public void onFinish(String result, String message) {
        Live.working = false;
        Live.status = "blocked".equals(result) ? "El buscador pide verificación" : "En espera";
        if ("blocked".equals(result)) {
            message = message + ". Abre la app, resuélvela en el navegador y toca «Ya la resolví». Si no, sigue sola más tarde.";
        }
        Live.detail = message;
        Live.log(message);
        updateNotification(message);
        pendingMessage = message;
        pendingResult = result;
        schedulePoll(500);
    }

    // ---------- Notificación ----------

    private Notification buildNotification(String text) {
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= 26 && nm.getNotificationChannel(CHANNEL) == null) {
            NotificationChannel ch = new NotificationChannel(CHANNEL, "Búsqueda en segundo plano", NotificationManager.IMPORTANCE_LOW);
            ch.setShowBadge(false);
            nm.createNotificationChannel(ch);
        }
        int flags = Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0;
        PendingIntent open = PendingIntent.getActivity(this, 0, new Intent(this, MainActivity.class), flags);
        PendingIntent stop = PendingIntent.getService(this, 1, new Intent(this, ScraperService.class).setAction(ACTION_STOP), flags);
        Notification.Builder b = Build.VERSION.SDK_INT >= 26 ? new Notification.Builder(this, CHANNEL) : new Notification.Builder(this);
        b.setSmallIcon(R.drawable.ic_stat)
                .setContentTitle(getString(R.string.app_name))
                .setContentText(text)
                .setOngoing(true)
                .setOnlyAlertOnce(true)
                .setContentIntent(open)
                .addAction(new Notification.Action.Builder(null, "Detener", stop).build());
        return b.build();
    }

    private static final String ALERTS = "olz_alerts";

    /** Aviso de un cliente (respondió, vio la propuesta…) con botones para contactarlo ya. */
    private void showAlert(JSONObject a) {
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        if (nm == null) {
            return;
        }
        if (Build.VERSION.SDK_INT >= 26 && nm.getNotificationChannel(ALERTS) == null) {
            NotificationChannel ch = new NotificationChannel(ALERTS, "Avisos de clientes", NotificationManager.IMPORTANCE_HIGH);
            ch.setDescription("Cuando alguien responde, escribe o abre tu propuesta");
            ch.enableVibration(true);
            nm.createNotificationChannel(ch);
        }
        int seq = a.optInt("seq");
        int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0);
        String open = a.optString("open");
        Intent list;
        if (a.optBoolean("thread")) {
            list = new Intent(this, ThreadActivity.class).putExtra("id", a.optInt("id")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        } else if ("mail".equals(open)) {
            list = new Intent(this, MailActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        } else if ("report".equals(open)) {
            list = new Intent(this, ReportActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        } else {
            list = new Intent(this, TodayActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        }
        Notification.Builder b = Build.VERSION.SDK_INT >= 26 ? new Notification.Builder(this, ALERTS) : new Notification.Builder(this);
        b.setSmallIcon(R.drawable.ic_stat)
                .setContentTitle(a.optString("title"))
                .setContentText(a.optString("text"))
                .setStyle(new Notification.BigTextStyle().bigText(a.optString("text")))
                .setAutoCancel(true)
                .setContentIntent(PendingIntent.getActivity(this, seq * 10, list, flags));
        if (Build.VERSION.SDK_INT < 26) {
            b.setPriority(Notification.PRIORITY_HIGH).setDefaults(Notification.DEFAULT_ALL);
        }
        String wa = a.optString("wa");
        String tel = a.optString("tel");
        if (!wa.isEmpty()) {
            Intent i = new Intent(Intent.ACTION_VIEW, android.net.Uri.parse(wa)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            b.addAction(new Notification.Action.Builder(null, "WhatsApp", PendingIntent.getActivity(this, seq * 10 + 1, i, flags)).build());
        }
        if (!tel.isEmpty()) {
            Intent i = new Intent(Intent.ACTION_DIAL, android.net.Uri.parse(tel)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            b.addAction(new Notification.Action.Builder(null, "Llamar", PendingIntent.getActivity(this, seq * 10 + 2, i, flags)).build());
        }
        b.addAction(new Notification.Action.Builder(null, a.optBoolean("thread") ? "Leer" : (open.isEmpty() ? "Ver lista" : "Ver"), PendingIntent.getActivity(this, seq * 10 + 3, list, flags)).build());
        try {
            nm.notify(1000 + (seq % 1000), b.build());
        } catch (SecurityException ignored) {
            // Sin permiso de notificaciones: queda en la lista «Contactar hoy».
        }
        Live.log("Aviso: " + a.optString("title"));
    }

    private void startInForeground(String text) {
        Notification n = buildNotification(text);
        if (Build.VERSION.SDK_INT >= 34) {
            startForeground(NOTIF_ID, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE);
        } else {
            startForeground(NOTIF_ID, n);
        }
    }

    private void updateNotification(String text) {
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        if (nm != null) {
            nm.notify(NOTIF_ID, buildNotification(text));
        }
    }
}
