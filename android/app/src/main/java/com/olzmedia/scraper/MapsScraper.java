package com.olzmedia.scraper;

import android.annotation.SuppressLint;
import android.content.Context;
import android.graphics.Bitmap;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.view.View;
import android.webkit.CookieManager;
import android.view.ViewGroup;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.URLEncoder;
import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Random;

/**
 * Recorre Google Maps con un navegador (WebView) como lo haría una persona: abre la búsqueda
 * en cada punto de la ciudad, baja la lista y entra a cada ficha para leer sus datos.
 * Todo corre en el hilo principal; las esperas se hacen con un Handler, no con sleep.
 */
final class MapsScraper {

    interface Listener {
        /** Un negocio leído. Devuelve true si era nuevo. */
        boolean onRow(int campaignId, JSONObject row);

        /** Terminó la búsqueda número {@code done} de la tanda. */
        void onProgress(int done, String status);

        /** result: done | stopped | error | blocked */
        void onFinish(String result, String message);

        /** Resultados de Google para un negocio sin correo: {pid, organic[], kg_website}. */
        void onEnrich(JSONObject result);
    }

    private static final String UA = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36";
    private static final long PAGE_TIMEOUT = 45_000;

    private final Context ctx;
    private final Handler h = new Handler(Looper.getMainLooper());
    private final Random rnd = new Random();
    private final String listJs;
    private final String placeJs;
    private final String searchJs;
    private final String bingJs;
    private final String ddgJs;
    /** Buscador en uso: duckduckgo, bing o google. */
    private String engine = "duckduckgo";
    private boolean autoEngine = true;
    /** En automático: si DuckDuckGo no trae nada para un negocio, se prueba una vez con Bing. */
    private boolean retried;
    private boolean enrichMode;
    private String lastUrl = "https://www.google.com/";
    /** No es final: si el proceso del navegador se cae, se crea uno nuevo. */
    WebView web;

    private Listener listener;
    private JSONObject params;
    private JSONArray items;
    private int itemIndex;
    private int perQuery;
    private int campaignId;
    private String city;
    private String country;
    private volatile boolean running;
    private volatile boolean stopRequested;
    private int token; // invalida esperas viejas cuando se cambia de paso

    // Estado de la búsqueda actual
    private final LinkedHashSet<String> links = new LinkedHashSet<>();
    private final List<String> toVisit = new ArrayList<>();
    private int visitIndex;
    private int polls;
    private int stale;
    private int newInItem;
    private int foundJob;

    @SuppressLint("SetJavaScriptEnabled")
    MapsScraper(Context ctx) {
        this.ctx = ctx.getApplicationContext();
        listJs = asset("olz_list.js");
        placeJs = asset("olz_place.js");
        searchJs = asset("olz_search.js");
        bingJs = asset("olz_bing.js");
        ddgJs = asset("olz_ddg.js");
        web = newWeb();
        layoutOffscreen();
    }

    @SuppressLint("SetJavaScriptEnabled")
    private WebView newWeb() {
        WebView w = new WebView(this.ctx);
        WebSettings s = w.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setUserAgentString(UA);
        s.setLoadsImagesAutomatically(false);
        s.setBlockNetworkImage(true);
        s.setMediaPlaybackRequiresUserGesture(true);
        s.setUseWideViewPort(true);
        s.setLoadWithOverviewMode(true);
        s.setGeolocationEnabled(false);
        CookieManager.getInstance().setAcceptCookie(true);
        w.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                String scheme = request.getUrl().getScheme();
                // Nunca abrir la app de Maps ni la tienda (intent://, market://).
                return !"https".equals(scheme) && !"http".equals(scheme);
            }

            @Override
            public void onPageStarted(WebView view, String url, Bitmap favicon) {
                super.onPageStarted(view, url, favicon);
                Live.beat();
            }

            @Override
            public boolean onRenderProcessGone(WebView view, RenderProcessGoneDetail detail) {
                // Android cerró el navegador por falta de memoria: sin esto la app entera se cerraría.
                renderGone(view);
                return true;
            }
        });
        // Dentro de la pantalla con scroll, los toques en el navegador son para el navegador (resolver la verificación).
        w.setOnTouchListener((v, e) -> {
            if (v.getParent() != null) {
                v.getParent().requestDisallowInterceptTouchEvent(true);
            }
            return false;
        });
        return w;
    }

    /** Reemplaza el navegador caído por uno nuevo y da por fallida la tanda (WordPress la reintenta). */
    private void renderGone(WebView dead) {
        if (dead != web) {
            return;
        }
        Live.log("El navegador se cerró (memoria); se abre uno nuevo");
        if (dead.getParent() instanceof ViewGroup) {
            ((ViewGroup) dead.getParent()).removeView(dead);
        }
        try {
            dead.destroy();
        } catch (Exception ignored) {
            // Ya estaba destruido.
        }
        web = newWeb();
        layoutOffscreen();
        if (running && listener != null) {
            running = false;
            token++;
            h.removeCallbacksAndMessages(null);
            listener.onFinish("error", "El navegador se cerró por memoria; se reintenta");
        }
    }

    /** El servicio detectó que la tanda no avanza: se cierra como error para que WordPress la reintente. */
    void abort(String msg) {
        if (running) {
            finish("error", msg);
        }
    }

    /** Sin pantalla el navegador igual necesita un tamaño para dibujar la lista. */
    void layoutOffscreen() {
        if (web.getParent() == null) {
            int w = View.MeasureSpec.makeMeasureSpec(1280, View.MeasureSpec.EXACTLY);
            int hh = View.MeasureSpec.makeMeasureSpec(1600, View.MeasureSpec.EXACTLY);
            web.measure(w, hh);
            web.layout(0, 0, 1280, 1600);
        }
        web.onResume();
        web.resumeTimers();
    }

    /** Vuelve a abrir la verificación con imágenes y zoom, para que se pueda resolver a mano. */
    void showCaptcha() {
        WebSettings s = web.getSettings();
        s.setBlockNetworkImage(false);
        s.setLoadsImagesAutomatically(true);
        s.setSupportZoom(true);
        s.setBuiltInZoomControls(true);
        s.setDisplayZoomControls(false);
        s.setLoadWithOverviewMode(false);
        s.setUseWideViewPort(false);
        web.stopLoading();
        web.loadUrl(lastUrl);
    }

    /** Después de resolverla: sin imágenes otra vez (más rápido y menos datos). */
    private void normalMode() {
        WebSettings s = web.getSettings();
        s.setBlockNetworkImage(true);
        s.setLoadsImagesAutomatically(false);
        s.setUseWideViewPort(true);
        s.setLoadWithOverviewMode(true);
    }

    boolean isRunning() {
        return running;
    }

    int foundJob() {
        return foundJob;
    }

    void start(JSONObject params, Listener l) throws JSONException {
        this.params = params;
        this.listener = l;
        this.items = params.getJSONArray("items");
        this.perQuery = Math.max(5, Math.min(120, params.optInt("per_query", 40)));
        this.campaignId = params.optInt("campaign_id", 0);
        this.city = params.optString("city", "");
        this.country = params.optString("country", "");
        this.itemIndex = 0;
        this.foundJob = 0;
        this.running = true;
        this.stopRequested = false;
        Live.captcha = false;
        normalMode();
        this.enrichMode = false;
        Live.beat();
        layoutOffscreen();
        nextItem();
    }

    /** Busca en Google el correo de negocios que no lo tienen. */
    void startEnrich(JSONObject params, Listener l) throws JSONException {
        this.listener = l;
        this.items = params.getJSONArray("items");
        String pref = Prefs.engine(ctx);
        this.autoEngine = "auto".equals(pref) || !("duckduckgo".equals(pref) || "google".equals(pref) || "bing".equals(pref));
        this.engine = autoEngine ? "duckduckgo" : pref;
        this.retried = false;
        this.itemIndex = 0;
        this.foundJob = 0;
        this.running = true;
        this.stopRequested = false;
        Live.captcha = false;
        normalMode();
        this.enrichMode = true;
        Live.beat();
        layoutOffscreen();
        nextSearch();
    }

    private void nextSearch() {
        if (stopRequested) {
            finish("stopped", "Detenido");
            return;
        }
        if (itemIndex >= items.length()) {
            finish("done", "Búsqueda de correos terminada (" + items.length() + " negocios)");
            return;
        }
        final JSONObject it = items.optJSONObject(itemIndex);
        if (it == null) {
            itemIndex++;
            nextSearch();
            return;
        }
        String url;
        try {
            url = searchUrl(engine, it.optString("q"), it.optString("gl", "co"));
        } catch (IOException e) {
            itemIndex++;
            nextSearch();
            return;
        }
        Live.detail = "Buscando correo " + (itemIndex + 1) + " de " + items.length() + " (" + engineName(engine) + "): " + it.optString("q");
        Live.log(engineName(engine) + ": " + it.optString("q"));
        polls = 0;
        final int t = ++token;
        lastUrl = url;
        web.loadUrl(url);
        h.postDelayed(() -> pollSearch(t, it), 2500);
    }

    private void pollSearch(final int t, final JSONObject it) {
        if (t != token || !running) {
            return;
        }
        polls++;
        web.evaluateJavascript("bing".equals(engine) ? bingJs : ("google".equals(engine) ? searchJs : ddgJs), value -> {
            Live.beat();
            if (t != token || !running) {
                return;
            }
            JSONObject r = parse(value);
            if (r != null && r.optBoolean("blocked")) {
                String next = nextEngine(engine);
                if (autoEngine && next != null) {
                    Live.log(engineName(engine) + " pidió verificación: sigo con " + engineName(next));
                    engine = next;
                    token++;
                    h.postDelayed(this::nextSearch, 3000);
                    return;
                }
                finish("blocked", engineName(engine) + " pidió verificación (captcha)");
                return;
            }
            if (r != null && r.optBoolean("consent")) {
                finish("error", "Google pide aceptar cookies en este teléfono: abre «Ver el navegador» y acepta");
                return;
            }
            if ((r == null || !r.optBoolean("ready")) && polls < 8) {
                h.postDelayed(() -> pollSearch(t, it), 1200);
                return;
            }
            boolean empty = r == null || r.optJSONArray("organic") == null || r.optJSONArray("organic").length() == 0;
            if (empty && autoEngine && "duckduckgo".equals(engine) && !retried) {
                // DuckDuckGo no encontró nada: este negocio se prueba una vez con Bing.
                retried = true;
                engine = "bing";
                token++;
                Live.log("Sin resultados en DuckDuckGo: pruebo con Bing");
                h.postDelayed(this::nextSearch, 2000);
                return;
            }
            if (retried && autoEngine) {
                engine = "duckduckgo"; // Se vuelve a DuckDuckGo para el siguiente negocio.
            }
            retried = false;
            token++;
            JSONObject out = new JSONObject();
            try {
                out.put("pid", it.optInt("pid"));
                out.put("organic", r == null ? new JSONArray() : r.optJSONArray("organic") == null ? new JSONArray() : r.optJSONArray("organic"));
                out.put("kg_website", r == null ? "" : r.optString("kg_website", ""));
            } catch (JSONException ignored) {
                // Solo texto y listas: no falla.
            }
            listener.onEnrich(out);
            itemIndex++;
            listener.onProgress(itemIndex, "Correo buscado " + itemIndex + " de " + items.length());
            // Más pausa que en Maps: Google Search es más estricto.
            h.postDelayed(this::nextSearch, "google".equals(engine) ? 15000 + rnd.nextInt(15000) : 5000 + rnd.nextInt(6000));
        });
    }

    static String engineName(String e) {
        return "bing".equals(e) ? "Bing" : ("google".equals(e) ? "Google" : "DuckDuckGo");
    }

    /** En automático, si un buscador pide verificación se sigue con el siguiente. */
    private static String nextEngine(String e) {
        if ("duckduckgo".equals(e)) {
            return "bing";
        }
        if ("bing".equals(e)) {
            return "google";
        }
        return null;
    }

    private static String searchUrl(String engine, String q, String gl) throws IOException {
        String qq = URLEncoder.encode(q, "UTF-8");
        String g = gl == null || gl.isEmpty() ? "co" : gl.toLowerCase(java.util.Locale.ROOT);
        if ("bing".equals(engine)) {
            return "https://www.bing.com/search?q=" + qq + "&setlang=es&cc=" + URLEncoder.encode(g.toUpperCase(java.util.Locale.ROOT), "UTF-8") + "&count=10";
        }
        if ("google".equals(engine)) {
            return "https://www.google.com/search?q=" + qq + "&hl=es&gl=" + URLEncoder.encode(g, "UTF-8") + "&num=10&pws=0";
        }
        String kl = java.util.Arrays.asList("co", "mx", "ar", "cl", "pe", "es", "us").contains(g) ? g + "-es" : "wt-wt";
        if ("us".equals(g)) {
            kl = "us-en";
        }
        return "https://html.duckduckgo.com/html/?q=" + qq + "&kl=" + kl;
    }

    void stop() {
        stopRequested = true;
    }

    private void finish(String result, String msg) {
        if (!running) {
            return;
        }
        running = false;
        token++;
        h.removeCallbacksAndMessages(null);
        if ("blocked".equals(result)) {
            // Se deja la página de verificación abierta para que el usuario la resuelva en la app.
            Live.captcha = true;
            showCaptcha();
        } else {
            web.stopLoading();
            web.loadUrl("about:blank");
        }
        listener.onFinish(result, msg);
    }

    private void nextItem() {
        if (stopRequested) {
            finish("stopped", "Detenido");
            return;
        }
        if (itemIndex >= items.length()) {
            finish("done", "Tanda terminada: " + foundJob + " negocios nuevos");
            return;
        }
        JSONObject it = items.optJSONObject(itemIndex);
        if (it == null) {
            itemIndex++;
            nextItem();
            return;
        }
        String q = it.optString("q", "").trim();
        String query = city.isEmpty() || q.toLowerCase().contains(city.toLowerCase()) ? q : q + " " + city;
        String url;
        try {
            url = "https://www.google.com/maps/search/" + URLEncoder.encode(query, "UTF-8").replace("+", "%20")
                    + "/@" + it.optDouble("lat") + "," + it.optDouble("lng") + "," + it.optInt("zoom", 14) + "z?hl=es";
        } catch (IOException e) {
            itemIndex++;
            nextItem();
            return;
        }
        links.clear();
        toVisit.clear();
        visitIndex = 0;
        polls = 0;
        stale = 0;
        newInItem = 0;
        Live.detail = "Buscando «" + q + "» · punto " + (itemIndex + 1) + " de " + items.length();
        Live.log("Buscando «" + query + "» (punto " + (itemIndex + 1) + "/" + items.length() + ")");
        final int t = ++token;
        lastUrl = url;
        web.loadUrl(url);
        h.postDelayed(() -> pollList(t), 3500);
    }

    private void pollList(final int t) {
        if (t != token || !running) {
            return;
        }
        if (stopRequested) {
            finish("stopped", "Detenido");
            return;
        }
        polls++;
        web.evaluateJavascript(listJs, value -> {
            Live.beat();
            if (t != token || !running) {
                return;
            }
            JSONObject r = parse(value);
            if (r == null) {
                retryOrSkipList(t);
                return;
            }
            if (r.optBoolean("blocked")) {
                finish("blocked", "Google Maps pidió verificación (captcha)");
                return;
            }
            if (r.optBoolean("consent")) {
                finish("error", "Google pide aceptar cookies en este teléfono: abre Google Maps una vez en «Ver el navegador» y acepta");
                return;
            }
            String single = r.optString("single", "");
            if (!single.isEmpty() && !"null".equals(single)) {
                links.add(single);
                startVisits();
                return;
            }
            if (!r.optBoolean("feed")) {
                if (r.optBoolean("none") || polls > 10) {
                    Live.log("Sin resultados en este punto");
                    endItem();
                } else {
                    h.postDelayed(() -> pollList(t), 1500);
                }
                return;
            }
            int before = links.size();
            JSONArray arr = r.optJSONArray("links");
            if (arr != null) {
                for (int i = 0; i < arr.length(); i++) {
                    String l = arr.optString(i);
                    if (validPlace(l)) {
                        links.add(l);
                    }
                }
            }
            stale = links.size() == before ? stale + 1 : 0;
            if (links.size() >= perQuery || r.optBoolean("end") || stale >= 7 || polls > 60) {
                startVisits();
            } else {
                h.postDelayed(() -> pollList(t), 1800 + rnd.nextInt(700));
            }
        });
    }

    private void retryOrSkipList(int t) {
        if (polls > 10) {
            endItem();
        } else {
            h.postDelayed(() -> pollList(t), 1500);
        }
    }

    private void startVisits() {
        Queue q = Queue.get(ctx);
        int skipped = 0;
        for (String l : links) {
            if (toVisit.size() >= perQuery) {
                break;
            }
            if (q.known(l)) {
                skipped++;
            } else {
                toVisit.add(l);
            }
        }
        Live.log(links.size() + " negocios en la lista" + (skipped > 0 ? " (" + skipped + " ya vistos)" : "") + "; leyendo " + toVisit.size());
        visitIndex = 0;
        visitNext();
    }

    private void visitNext() {
        if (stopRequested) {
            finish("stopped", "Detenido");
            return;
        }
        if (visitIndex >= toVisit.size()) {
            endItem();
            return;
        }
        final String link = toVisit.get(visitIndex);
        final int t = ++token;
        polls = 0;
        lastUrl = link;
        web.loadUrl(link);
        h.postDelayed(() -> pollPlace(t, link), 2500);
        h.postDelayed(() -> {
            if (t == token && running) {
                Live.log("La ficha tardó demasiado; se sigue con la próxima");
                visitIndex++;
                visitNext();
            }
        }, PAGE_TIMEOUT);
    }

    private void pollPlace(final int t, final String link) {
        if (t != token || !running) {
            return;
        }
        polls++;
        web.evaluateJavascript(placeJs, value -> {
            Live.beat();
            if (t != token || !running) {
                return;
            }
            JSONObject r = parse(value);
            if (r != null && r.optBoolean("blocked")) {
                finish("blocked", "Google Maps pidió verificación (captcha)");
                return;
            }
            if (r == null || r.optString("nombre", "").isEmpty()) {
                if (polls < 12) {
                    h.postDelayed(() -> pollPlace(t, link), 1000);
                } else {
                    token++;
                    visitIndex++;
                    h.postDelayed(this::visitNext, 1000);
                }
                return;
            }
            token++;
            if (!r.optBoolean("cerrado")) {
                JSONObject row = toRow(r, link);
                if (listener.onRow(campaignId, row)) {
                    foundJob++;
                    newInItem++;
                    Live.foundJob = foundJob;
                    Live.log("✓ " + row.optString("nombre") + (row.optString("sitio_web").isEmpty() ? " · sin web" : ""));
                }
            } else {
                Live.log("Cerrado permanentemente: " + r.optString("nombre"));
            }
            visitIndex++;
            // Pausa variable entre fichas, como una persona.
            h.postDelayed(this::visitNext, 1500 + rnd.nextInt(2000));
        });
    }

    private void endItem() {
        token++;
        itemIndex++;
        listener.onProgress(itemIndex, "Punto " + itemIndex + " de " + items.length() + ": " + newInItem + " nuevos");
        h.postDelayed(this::nextItem, 2500 + rnd.nextInt(2500));
    }

    private JSONObject toRow(JSONObject r, String link) {
        JSONObject row = new JSONObject();
        try {
            row.put("nombre", r.optString("nombre"));
            row.put("categoria", r.optString("categoria"));
            row.put("direccion", r.optString("direccion"));
            row.put("telefono", r.optString("telefono"));
            row.put("sitio_web", r.optString("sitio_web"));
            row.put("calificacion", r.optString("calificacion"));
            row.put("resenas", r.optString("resenas"));
            row.put("horario", r.optString("horario"));
            row.put("coordenadas", r.optString("coordenadas"));
            row.put("instagram", r.optString("instagram"));
            row.put("facebook", r.optString("facebook"));
            row.put("whatsapp", r.optString("whatsapp"));
            row.put("senales", r.optString("senales"));
            row.put("plus_code", r.optString("plus_code"));
            row.put("descripcion", r.optString("descripcion"));
            row.put("precio", r.optString("precio"));
            row.put("menu", r.optString("menu"));
            row.put("reservas", r.optString("reservas"));
            row.put("servicios", r.optString("servicios"));
            row.put("fotos", r.optString("fotos"));
            row.put("url_maps", link);
            row.put("ciudad", city);
            row.put("pais", country);
            row.put("fuente", "google_maps_app");
        } catch (JSONException ignored) {
            // put() solo falla con números no válidos; aquí todo es texto.
        }
        return row;
    }

    static boolean validPlace(String url) {
        if (url == null) {
            return false;
        }
        Uri u = Uri.parse(url);
        String host = u.getHost() == null ? "" : u.getHost();
        String path = u.getPath() == null ? "" : u.getPath();
        return "https".equals(u.getScheme()) && (host.equals("www.google.com") || host.matches("www\\.google\\.[a-z.]+")) && path.startsWith("/maps/place/");
    }

    /** evaluateJavascript devuelve el texto del JSON entre comillas; se decodifica dos veces. */
    private static JSONObject parse(String value) {
        if (value == null || "null".equals(value)) {
            return null;
        }
        try {
            String inner = new JSONArray("[" + value + "]").getString(0);
            return new JSONObject(inner);
        } catch (JSONException e) {
            return null;
        }
    }

    private String asset(String name) {
        try (InputStream in = ctx.getAssets().open(name)) {
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            byte[] buf = new byte[4096];
            int n;
            while ((n = in.read(buf)) > 0) {
                b.write(buf, 0, n);
            }
            return b.toString("UTF-8");
        } catch (IOException e) {
            throw new IllegalStateException("Falta " + name, e);
        }
    }
}
