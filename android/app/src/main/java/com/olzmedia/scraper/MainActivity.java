package com.olzmedia.scraper;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.PowerManager;
import android.provider.Settings;
import android.text.InputType;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.webkit.WebView;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/** Pantalla principal: conexión con la web, estado en vivo y opciones para que no se duerma. */
public class MainActivity extends Activity {

    private static final int BG = Color.parseColor("#0A0B0F");
    private static final int CARD = Color.parseColor("#14161D");
    private static final int YELLOW = Color.parseColor("#F6C200");
    private static final int CYAN = Color.parseColor("#00D4D4");
    private static final int TEXT = Color.parseColor("#E8EAF0");
    private static final int MUTED = Color.parseColor("#8A90A2");

    private final Handler h = new Handler(Looper.getMainLooper());
    private EditText site;
    private EditText key;
    private TextView status;
    private TextView detail;
    private TextView counts;
    private TextView log;
    private Button toggle;
    private Button battery;
    private CheckBox keepScreen;
    private CheckBox showBrowser;
    private FrameLayout browserBox;
    private LinearLayout captchaCard;
    private Button todayBtn;
    private TextView todaySub;
    private LinearLayout settingsBox;
    private TextView settingsToggle;
    private LinearLayout summaryBox;
    private LinearLayout healthBox;
    private View screen;
    private long summaryAt;
    private LinearLayout sitesRow;
    private FrameLayout captchaBox;
    private boolean dimmed;

    private final Runnable tick = new Runnable() {
        @Override
        public void run() {
            refresh();
            h.postDelayed(this, 1000);
        }
    };

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(BG);
        getWindow().setNavigationBarColor(BG);

        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(BG);
        scroll.setFillViewport(true);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(16), dp(20), dp(16), dp(24));
        scroll.addView(root);

        // Marca: 5 puntos de color + olz.media
        LinearLayout brand = new LinearLayout(this);
        brand.setGravity(Gravity.CENTER_VERTICAL);
        String[] dots = {"#F6C200", "#F07820", "#E84040", "#2B59C3", "#00D4D4"};
        for (String d : dots) {
            View v = new View(this);
            GradientDrawable g = new GradientDrawable();
            g.setColor(Color.parseColor(d));
            g.setCornerRadius(dp(2));
            v.setBackground(g);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(9), dp(9));
            lp.rightMargin = dp(3);
            brand.addView(v, lp);
        }
        TextView word = new TextView(this);
        word.setText("  " + BuildConfig.BRAND_WORD);
        word.setTextColor(TEXT);
        word.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        word.setTextSize(16);
        brand.addView(word);
        root.addView(brand);

        // Webs: OLZ Media, Molivoco, ilpedido… Se toca una para trabajar para ella.
        android.widget.HorizontalScrollView hs = new android.widget.HorizontalScrollView(this);
        hs.setHorizontalScrollBarEnabled(false);
        sitesRow = new LinearLayout(this);
        sitesRow.setOrientation(LinearLayout.HORIZONTAL);
        hs.addView(sitesRow);
        LinearLayout.LayoutParams hsl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        hsl.topMargin = dp(12);
        root.addView(hs, hsl);

        // 1. Contactar hoy: lo más importante, arriba y grande
        LinearLayout td = card(root);
        TextView tt = label("Contactar hoy", TEXT, 22);
        tt.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        td.addView(tt);
        todaySub = label("Quién te respondió, a quién llamar y a quién escribir por WhatsApp, en orden.", MUTED, 14);
        td.addView(todaySub);
        todayBtn = button("Ver la lista", true);
        todayBtn.setTextSize(18);
        LinearLayout.LayoutParams tbl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(62));
        tbl.topMargin = dp(12);
        todayBtn.setLayoutParams(tbl);
        todayBtn.setOnClickListener(v -> {
            if (Prefs.key(this).isEmpty()) {
                toast("Primero conecta tu web en «Configuración».");
                showSettings(true);
                return;
            }
            Nav.go(this, Nav.CONTACT);
        });
        td.addView(todayBtn);

        // Resumen con tus números (se toca para ir a cada pantalla)
        healthBox = new LinearLayout(this);
        healthBox.setOrientation(LinearLayout.VERTICAL);
        root.addView(healthBox);
        summaryBox = new LinearLayout(this);
        summaryBox.setOrientation(LinearLayout.VERTICAL);
        root.addView(summaryBox);

        // 2. Estado de la búsqueda
        LinearLayout st = card(root);
        TextView sh = label("Búsqueda de negocios", MUTED, 13);
        st.addView(sh);
        status = label("", TEXT, 18);
        status.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        st.addView(status);
        detail = label("", MUTED, 14);
        st.addView(detail);
        counts = label("", CYAN, 13);
        counts.setPadding(0, dp(6), 0, 0);
        st.addView(counts);
        toggle = button("", false);
        toggle.setOnClickListener(v -> onToggle());
        st.addView(toggle);

        // Buscador para encontrar correos
        TextView eh = label("Buscador para encontrar correos", MUTED, 13);
        eh.setPadding(0, dp(12), 0, 0);
        st.addView(eh);
        LinearLayout engines = new LinearLayout(this);
        engines.setOrientation(LinearLayout.HORIZONTAL);
        st.addView(engines);
        TextView ehelp = label("", MUTED, 12);
        st.addView(ehelp);
        renderEngines(engines, ehelp);

        // Verificación de Google (captcha) que el usuario puede resolver
        captchaCard = card(root);
        TextView ct = label("El buscador pide verificación", YELLOW, 17);
        ct.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        captchaCard.addView(ct);
        captchaCard.addView(label("Resuélvela en el navegador de abajo (marca la casilla o elige las imágenes) y toca el botón. Si no puedes ahora, el teléfono sigue solo más tarde.", TEXT, 14));
        Button solved = button("Ya la resolví, seguir", true);
        solved.setOnClickListener(v -> {
            ScraperService s = ScraperService.instance;
            if (s != null) {
                s.unblock();
            } else {
                Live.captcha = false;
            }
            toast("Listo, sigue buscando.");
        });
        Button reload = button("Volver a mostrar la verificación", false);
        reload.setOnClickListener(v -> {
            ScraperService s = ScraperService.instance;
            if (s != null && s.scraper != null) {
                s.scraper.showCaptcha();
            }
        });
        captchaBox = new FrameLayout(this);
        captchaBox.setBackgroundColor(Color.WHITE);
        LinearLayout.LayoutParams cbl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(520));
        cbl.topMargin = dp(10);
        captchaCard.addView(captchaBox, cbl);
        captchaCard.addView(reload);
        captchaCard.addView(solved);
        captchaCard.setVisibility(View.GONE);

        // 3. Configuración (plegada cuando ya está conectado)
        settingsToggle = label("", MUTED, 15);
        settingsToggle.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        settingsToggle.setPadding(dp(4), dp(22), 0, dp(6));
        settingsToggle.setOnClickListener(v -> showSettings(settingsBox.getVisibility() != View.VISIBLE));
        root.addView(settingsToggle);
        settingsBox = new LinearLayout(this);
        settingsBox.setOrientation(LinearLayout.VERTICAL);
        root.addView(settingsBox);

        LinearLayout cn = card(settingsBox);
        cn.addView(label("Dirección de tu web", TEXT, 14));
        site = input(BuildConfig.DEFAULT_SITE, InputType.TYPE_TEXT_VARIATION_URI);
        site.setText(Prefs.site(this).isEmpty() ? BuildConfig.DEFAULT_SITE : Prefs.site(this));
        cn.addView(site);
        cn.addView(label("Clave del teléfono (WordPress → Prospectos → Teléfono). Puedes guardar varias webs (OLZ Media, Molivoco, ilpedido) y cambiar arriba.", TEXT, 14));
        key = input("64 letras y números", InputType.TYPE_TEXT_VARIATION_PASSWORD);
        key.setText(Prefs.key(this));
        cn.addView(key);
        Button save = button("Guardar", false);
        save.setOnClickListener(v -> onSave());
        cn.addView(save);

        // Para que no se duerma
        LinearLayout op = card(settingsBox);
        op.addView(label("Para que siga con la pantalla apagada", TEXT, 15));
        battery = button("Quitar el ahorro de batería", false);
        battery.setOnClickListener(v -> askBattery());
        op.addView(battery);
        // Xiaomi, Redmi, POCO, Huawei, Oppo, Vivo… cierran las apps en segundo plano si no tienen «Inicio automático».
        String maker = Build.MANUFACTURER == null ? "" : Build.MANUFACTURER.toLowerCase(java.util.Locale.ROOT);
        if (maker.matches(".*(xiaomi|redmi|poco|huawei|honor|oppo|vivo|realme|oneplus|samsung|tecno|infinix).*")) {
            Button auto = button("Permitir inicio automático (" + Build.MANUFACTURER + ")", false);
            auto.setOnClickListener(v -> openAutostart(maker));
            op.addView(auto);
            op.addView(label("Actívalo para esta app y, en «Ahorro de batería» de la app, elige «Sin restricciones». Sin eso el teléfono la cierra a los minutos de apagar la pantalla.", MUTED, 12));
        }
        keepScreen = check("Modo cargador: con la app abierta, la pantalla queda encendida y casi negra mientras busca (lo más estable)");
        keepScreen.setChecked(Prefs.keepScreen(this));
        keepScreen.setOnCheckedChangeListener((b, on) -> {
            Prefs.setKeepScreen(this, on);
            applyScreen();
        });
        op.addView(keepScreen);
        showBrowser = check("Ver lo que hace el navegador");
        showBrowser.setChecked(Prefs.showBrowser(this));
        showBrowser.setOnCheckedChangeListener((b, on) -> {
            Prefs.setShowBrowser(this, on);
            attachBrowser();
        });
        op.addView(showBrowser);
        browserBox = new FrameLayout(this);
        op.addView(browserBox, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(360)));

        // Actividad
        LinearLayout lg = card(settingsBox);
        lg.addView(label("Actividad", TEXT, 15));
        log = label("", MUTED, 12);
        log.setTypeface(Typeface.MONOSPACE);
        lg.addView(log);

        showSettings(Prefs.key(this).isEmpty());
        renderSites();
        screen = Nav.wrap(this, scroll, Nav.HOME);
        setContentView(screen);

        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 1);
        }
        if (Prefs.enabled(this) && ScraperService.instance == null) {
            ScraperService.start(this);
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        h.post(tick);
        summaryAt = 0;
        renderSites();
        attachBrowser();
        applyScreen();
    }

    @Override
    protected void onPause() {
        h.removeCallbacks(tick);
        detachBrowser();
        super.onPause();
    }

    private void onSave() {
        String s = Prefs.cleanSite(site.getText().toString());
        String k = key.getText().toString().trim().toLowerCase();
        if (!s.startsWith("https://")) {
            toast("La dirección debe empezar por https://");
            return;
        }
        if (!k.matches("[a-f0-9]{64}")) {
            toast("La clave tiene 64 letras (a–f) y números. Cópiala de WordPress → Teléfono.");
            return;
        }
        site.setText(s);
        Prefs.save(this, s, k);
        Prefs.use(this, s, k);
        Prefs.setEnabled(this, true);
        renderSites();
        showSettings(false);
        if (ScraperService.instance != null) {
            stopService(new Intent(this, ScraperService.class));
        }
        h.postDelayed(() -> ScraperService.start(this), 400);
        toast("Guardado. Conectando…");
    }

    private void renderEngines(LinearLayout box, TextView help) {
        box.removeAllViews();
        String cur = Prefs.engine(this);
        String[][] opts = {{"auto", "Automático"}, {"duckduckgo", "DuckDuckGo"}, {"google", "Google"}, {"bing", "Bing"}};
        for (String[] o : opts) {
            TextView c = Ui.chip(this, o[1], o[0].equals(cur));
            c.setTextSize(12);
            c.setPadding(dp(8), dp(8), dp(8), dp(8));
            c.setSingleLine(true);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, "duckduckgo".equals(o[0]) || "auto".equals(o[0]) ? 1.25f : 1f);
            lp.topMargin = dp(6);
            lp.rightMargin = dp(4);
            c.setOnClickListener(v -> {
                Prefs.setEngine(this, o[0]);
                renderEngines(box, help);
                toast("Buscador: " + o[1] + ". Se usa desde la próxima búsqueda de correos.");
            });
            box.addView(c, lp);
        }
        String h;
        switch (cur) {
            case "duckduckgo":
                h = "Rápido y casi nunca pide verificación.";
                break;
            case "google":
                h = "Los mejores resultados, pero pide verificación (captcha) seguido: va más lento.";
                break;
            case "bing":
                h = "Rápido, pero a veces trae resultados que no son del negocio.";
                break;
            default:
                h = "Recomendado: DuckDuckGo; si no encuentra nada prueba Bing, y si uno pide verificación sigue con el otro.";
        }
        help.setText(h);
    }

    /** Botones de las webs guardadas; la activa en amarillo. «+ Otra web» abre la configuración vacía. */
    private void renderSites() {
        if (sitesRow == null) {
            return;
        }
        sitesRow.removeAllViews();
        org.json.JSONArray a = Prefs.sites(this);
        String cur = Prefs.site(this);
        for (int i = 0; i < a.length(); i++) {
            final org.json.JSONObject o = a.optJSONObject(i);
            if (o == null) {
                continue;
            }
            final String s = o.optString("site");
            boolean on = s.equals(cur);
            TextView chip = siteChip((on ? "● " : "") + Prefs.host(s), on);
            if (!on) {
                chip.setOnClickListener(v -> switchSite(s, o.optString("key")));
                chip.setOnLongClickListener(v -> {
                    new android.app.AlertDialog.Builder(this)
                            .setMessage("¿Quitar " + Prefs.host(s) + " de la app? (En la web no se borra nada.)")
                            .setPositiveButton("Quitar", (d, w) -> {
                                Prefs.removeSite(this, s);
                                renderSites();
                            })
                            .setNegativeButton("Cancelar", null)
                            .show();
                    return true;
                });
            }
            sitesRow.addView(chip);
        }
        TextView add = siteChip("+ Otra web", false);
        add.setOnClickListener(v -> {
            site.setText("");
            key.setText("");
            showSettings(true);
            site.requestFocus();
            toast("Pon la dirección y la clave de la otra web y toca «Guardar».");
        });
        sitesRow.addView(add);
    }

    private TextView siteChip(String text, boolean on) {
        TextView t = new TextView(this);
        t.setText(text);
        t.setTextSize(13);
        t.setTypeface(Typeface.MONOSPACE, on ? Typeface.BOLD : Typeface.NORMAL);
        t.setTextColor(on ? Color.BLACK : TEXT);
        t.setBackground(roundBg(on ? YELLOW : Color.parseColor("#232634")));
        t.setPadding(dp(12), dp(8), dp(12), dp(8));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.rightMargin = dp(8);
        t.setLayoutParams(lp);
        return t;
    }

    /** Pasa a trabajar para otra web: reinicia la búsqueda con sus campañas, avisos y negocios. */
    private void switchSite(String s, String k) {
        Prefs.use(this, s, k);
        site.setText(s);
        key.setText(k);
        Live.todayCount = -1;
        Live.unread = 0;
        Live.foundJob = 0;
        Live.captcha = false;
        Live.log("Ahora trabajando para " + Prefs.host(s));
        summaryAt = 0;
        renderSites();
        if (Prefs.enabled(this)) {
            if (ScraperService.instance != null) {
                stopService(new Intent(this, ScraperService.class));
            }
            h.postDelayed(() -> ScraperService.start(this), 600);
        }
        toast("Ahora trabajando para " + Prefs.host(s));
    }

    private void showSettings(boolean open) {
        settingsBox.setVisibility(open ? View.VISIBLE : View.GONE);
        settingsToggle.setText((open ? "▾ " : "▸ ") + "Configuración y actividad");
    }

    private void onToggle() {
        if (ScraperService.instance == null) {
            if (Prefs.key(this).isEmpty()) {
                toast("Primero conecta tu web en «Configuración».");
                showSettings(true);
                return;
            }
            Prefs.setEnabled(this, true);
            Prefs.setSearchOn(this, true);
            ScraperService.start(this);
        } else {
            boolean on = !Prefs.searchOn(this);
            Prefs.setSearchOn(this, on);
            toast(on ? "Búsqueda reanudada." : "Búsqueda en pausa. Los avisos de clientes siguen llegando.");
            if (!on) {
                Live.status = "Búsqueda en pausa";
                Live.detail = "Los avisos de clientes siguen activos.";
            }
        }
        h.postDelayed(this::attachBrowser, 600);
    }

    private void loadSummary() {
        if (Prefs.key(this).isEmpty() || System.currentTimeMillis() - summaryAt < 60000) {
            return;
        }
        summaryAt = System.currentTimeMillis();
        Ui.api(this, "summary", null, this::renderSummary, e -> summaryAt = System.currentTimeMillis() - 45000);
        Ui.api(this, "health", null, this::renderHealth, e -> { });
    }

    private LinearLayout tile(String value, String name, int color, Runnable go) {
        LinearLayout t = new LinearLayout(this);
        t.setOrientation(LinearLayout.VERTICAL);
        t.setPadding(dp(12), dp(10), dp(12), dp(10));
        t.setBackground(Ui.round(this, Ui.CARD2, 10, 0));
        TextView v = Ui.title(this, value, 22);
        v.setTextColor(color);
        v.setPadding(0, 0, 0, 0);
        t.addView(v);
        TextView n = Ui.label(this, name + (go != null ? " ›" : ""), MUTED, 12);
        n.setPadding(0, 0, 0, 0);
        t.addView(n);
        if (go != null) {
            t.setOnClickListener(x -> go.run());
        }
        return t;
    }

    private void goMetric(String metric, String period) {
        startActivity(new Intent(this, MetricActivity.class).putExtra("metric", metric).putExtra("period", period));
    }

    private void goBusiness(String filter) {
        Intent i = new Intent(this, ProspectsActivity.class).putExtra("filter", filter);
        i.addFlags(Intent.FLAG_ACTIVITY_REORDER_TO_FRONT);
        startActivity(i);
    }

    /** Revisión para dejarlo trabajando solo: solo muestra lo que hay que arreglar. */
    private void renderHealth(org.json.JSONObject r) {
        healthBox.removeAllViews();
        org.json.JSONArray cs = r.optJSONArray("checks");
        int bad = 0;
        LinearLayout c = Ui.card(this, healthBox);
        TextView h = Ui.title(this, "", 16);
        c.addView(h);
        for (int i = 0; cs != null && i < cs.length(); i++) {
            org.json.JSONObject x = cs.optJSONObject(i);
            if (x == null || "ok".equals(x.optString("level"))) {
                continue;
            }
            bad++;
            boolean red = "bad".equals(x.optString("level"));
            TextView t = Ui.label(this, (red ? "⛔ " : "⚠️ ") + x.optString("title"), red ? Ui.RED : YELLOW, 14);
            t.setPadding(0, dp(8), 0, 0);
            c.addView(t);
            TextView f = Ui.label(this, x.optString("fix"), MUTED, 12);
            f.setVisibility(View.GONE);
            c.addView(f);
            t.setOnClickListener(v -> f.setVisibility(f.getVisibility() == View.VISIBLE ? View.GONE : View.VISIBLE));
        }
        if (bad == 0) {
            h.setText("✅ Todo listo para trabajar solo");
            h.setTextColor(Ui.OK);
        } else {
            h.setText("Revisión: " + bad + (bad == 1 ? " cosa por arreglar" : " cosas por arreglar"));
            c.addView(Ui.label(this, "Toca cada una para ver cómo arreglarla.", MUTED, 12));
        }
    }

    private void renderSummary(org.json.JSONObject r) {
        summaryBox.removeAllViews();
        Live.todayCount = r.optInt("contact", Live.todayCount);
        Live.unread = r.optInt("unread", Live.unread);
        if (Live.unread > 0) {
            LinearLayout un = Ui.card(this, summaryBox);
            TextView ut = Ui.title(this, "✉ " + Live.unread + (Live.unread == 1 ? " respuesta sin leer" : " respuestas sin leer") + "  ›", 16);
            ut.setTextColor(Ui.OK);
            un.addView(ut);
            un.setOnClickListener(x -> Nav.go(this, Nav.INBOX));
        }
        org.json.JSONObject d = r.optJSONObject("today");
        org.json.JSONObject w = r.optJSONObject("week");
        org.json.JSONObject s = r.optJSONObject("send");
        if (d == null || w == null || s == null) {
            return;
        }
        LinearLayout c = Ui.card(this, summaryBox);
        TextView h1 = Ui.title(this, "Hoy", 17);
        c.addView(h1);
        c.addView(Ui.label(this, "Toca un número para ver quiénes son.", MUTED, 12));
        c.addView(Ui.row(this,
                tile(s.optInt("sent") + "/" + s.optInt("limit"), "correos enviados", s.optBoolean("paused") ? Ui.RED : YELLOW, () -> goMetric("enviados", "today")),
                tile(String.valueOf(d.optInt("abiertos")), "los abrieron", CYAN, () -> goMetric("abiertos", "today"))));
        c.addView(Ui.row(this,
                tile(String.valueOf(d.optInt("diagnostico")), "vieron su diagnóstico", TEXT, () -> goMetric("diagnostico", "today")),
                tile(String.valueOf(d.optInt("respondieron")), "respondieron", Ui.OK, () -> goMetric("respondieron", "today"))));
        c.addView(Ui.row(this,
                tile(String.valueOf(d.optInt("encontrados")), "negocios nuevos", TEXT, () -> goMetric("encontrados", "today")),
                tile(String.valueOf(d.optInt("whatsapp")), "WhatsApp enviados", Ui.GREEN, () -> goMetric("whatsapp", "today"))));
        TextView sendTxt = Ui.label(this, s.optString("text"), s.optBoolean("paused") ? Ui.RED : MUTED, 13);
        sendTxt.setPadding(0, dp(10), 0, 0);
        c.addView(sendTxt);

        LinearLayout k = Ui.card(this, summaryBox);
        k.addView(Ui.title(this, "Últimos 7 días", 17));
        k.addView(Ui.row(this,
                tile(String.valueOf(w.optInt("enviados")), "correos", YELLOW, () -> goMetric("enviados", "week")),
                tile(String.valueOf(w.optInt("abiertos")), "abiertos", CYAN, () -> goMetric("abiertos", "week")),
                tile(String.valueOf(w.optInt("respondieron")), "respuestas", Ui.OK, () -> goMetric("respondieron", "week"))));
        k.addView(Ui.row(this,
                tile(String.valueOf(w.optInt("diagnostico")), "diagnósticos", TEXT, () -> goMetric("diagnostico", "week")),
                tile(String.valueOf(w.optInt("whatsapp")), "WhatsApp", Ui.GREEN, () -> goMetric("whatsapp", "week")),
                tile(String.valueOf(w.optInt("encontrados")), "nuevos", TEXT, () -> goMetric("encontrados", "week"))));
        k.addView(Ui.row(this,
                tile(String.valueOf(w.optInt("propuestas")), "propuestas", TEXT, () -> goMetric("propuestas", "week")),
                tile(String.valueOf(w.optInt("aceptadas")), "aceptadas", YELLOW, () -> goMetric("aceptadas", "week")),
                tile(String.valueOf(w.optInt("ganados")), "clientes", Ui.OK, () -> goMetric("ganados", "week"))));
        org.json.JSONObject money = r.optJSONObject("money");
        if (money != null) {
            k.addView(Ui.row(this,
                    tile(money.optString("pipeline"), "en juego (propuestas)", YELLOW, () -> goBusiness("propuesta")),
                    tile(money.optString("won30"), "ganado en 30 días", Ui.OK, () -> goBusiness("cliente"))));
        }

        org.json.JSONArray calls = r.optJSONArray("calls");
        if (calls != null && calls.length() > 0) {
            LinearLayout cl = Ui.card(this, summaryBox);
            cl.addView(Ui.title(this, "📅 Próximas llamadas", 17));
            for (int i = 0; i < calls.length(); i++) {
                org.json.JSONObject x = calls.optJSONObject(i);
                if (x == null) {
                    continue;
                }
                if (i > 0) {
                    cl.addView(Ui.divider(this));
                }
                LinearLayout row = Ui.listRow(this, x.optString("name"), x.optString("when") + (x.optString("phone").isEmpty() ? "" : " · " + x.optString("phone")) + (x.optString("note").isEmpty() ? "" : " · «" + x.optString("note") + "»"), "", MUTED);
                int pid = x.optInt("id");
                row.setOnClickListener(v -> Ui.openProspect(this, pid));
                cl.addView(row);
            }
        }
        LinearLayout rp = Ui.card(this, summaryBox);
        TextView rpt = Ui.title(this, "📊 Informe semanal  ›", 16);
        rp.addView(rpt);
        rp.addView(Ui.label(this, "Qué campañas y mensajes traen respuestas y ventas, y qué hacer.", MUTED, 12));
        rp.setOnClickListener(v -> startActivity(new Intent(this, ReportActivity.class)));

        org.json.JSONArray best = r.optJSONArray("best");
        if (best != null && best.length() > 0) {
            LinearLayout b = Ui.card(this, summaryBox);
            b.addView(Ui.title(this, "Lo que más responde", 17));
            b.addView(Ui.label(this, "Últimos 60 días. Busca más de esto.", MUTED, 12));
            for (int i = 0; i < best.length(); i++) {
                org.json.JSONObject x = best.optJSONObject(i);
                if (x != null) {
                    b.addView(Ui.label(this, (i + 1) + ". " + x.optString("label") + " — " + x.optInt("rate") + " % (" + x.optInt("replies") + " de " + x.optInt("sent") + ")", TEXT, 14));
                }
            }
        }

        org.json.JSONArray camps = r.optJSONArray("campaigns");
        if (camps != null && camps.length() > 0) {
            LinearLayout cp = Ui.card(this, summaryBox);
            cp.addView(Ui.title(this, "Campañas activas", 17));
            for (int i = 0; i < camps.length(); i++) {
                org.json.JSONObject x = camps.optJSONObject(i);
                if (x == null) {
                    continue;
                }
                int total = Math.max(1, x.optInt("total"));
                int pct = Math.min(100, Math.round(100f * x.optInt("done") / total));
                TextView nm = Ui.label(this, x.optString("name"), TEXT, 14);
                nm.setPadding(0, dp(8), 0, 0);
                cp.addView(nm);
                android.widget.ProgressBar pb = new android.widget.ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
                pb.setMax(100);
                pb.setProgress(pct);
                if (android.os.Build.VERSION.SDK_INT >= 21) {
                    pb.setProgressTintList(android.content.res.ColorStateList.valueOf(YELLOW));
                }
                cp.addView(pb, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(8)));
                cp.addView(Ui.label(this, pct + " % · " + x.optInt("found") + " encontrados", MUTED, 12));
            }
        }
    }

    private void refresh() {
        Nav.update(screen);
        loadSummary();
        boolean on = ScraperService.instance != null;
        status.setText(on ? (Live.connected ? "● " + Live.status : "○ " + Live.status) : "Detenido");
        status.setTextColor(on && Live.connected ? (Live.working ? YELLOW : CYAN) : MUTED);
        detail.setText(on ? Live.detail : (Prefs.key(this).isEmpty() ? "Primero conecta tu web abajo, en «Configuración»." : "Toca «Activar»: el teléfono busca negocios nuevos y te avisa cuando un cliente responde."));
        int pend = Queue.get(this).pending();
        counts.setText(on ? "Esta tanda: " + Live.foundJob + " nuevos" + (pend > 0 ? " · por enviar: " + pend : "") : "");
        counts.setVisibility(on ? View.VISIBLE : View.GONE);
        toggle.setText(!on ? "Activar" : (Prefs.searchOn(this) ? "Pausar búsqueda" : "Reanudar búsqueda"));
        int tc = Live.todayCount;
        todayBtn.setText(tc > 0 ? "Contactar ahora (" + tc + ")" : (tc == 0 ? "Ver la lista" : "Abrir la lista"));
        if (tc == 0) {
            todaySub.setText("Todo al día por ahora. Lo nuevo aparece aquí solo.");
        } else if (tc > 0) {
            todaySub.setText(tc == 1 ? "1 negocio te espera. Toca el botón y sigue el orden." : tc + " negocios te esperan. Toca el botón y sigue el orden.");
        }
        log.setText(Live.logText());
        PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
        boolean ignoring = Build.VERSION.SDK_INT < 23 || pm.isIgnoringBatteryOptimizations(getPackageName());
        battery.setText(ignoring ? "Ahorro de batería: desactivado ✓" : "Quitar el ahorro de batería");
        battery.setEnabled(!ignoring);
        applyScreen();
        captchaCard.setVisibility(on && Live.captcha ? View.VISIBLE : View.GONE);
        if (!Live.captcha && captchaBox.getChildCount() > 0) {
            detachBrowser();
        }
        if (on && (Live.captcha ? captchaBox.getChildCount() == 0 : (showBrowser.isChecked() && browserBox.getChildCount() == 0))) {
            attachBrowser();
        }
    }

    /** Pantalla encendida y oscura solo mientras busca y con el modo cargador activo. */
    private void applyScreen() {
        boolean want = Prefs.keepScreen(this) && ScraperService.instance != null && Live.working;
        if (want == dimmed) {
            return;
        }
        dimmed = want;
        WindowManager.LayoutParams lp = getWindow().getAttributes();
        if (want) {
            getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
            lp.screenBrightness = 0.01f;
        } else {
            getWindow().clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
            lp.screenBrightness = WindowManager.LayoutParams.BRIGHTNESS_OVERRIDE_NONE;
        }
        getWindow().setAttributes(lp);
    }

    private void attachBrowser() {
        ScraperService s = ScraperService.instance;
        if (s == null || s.scraper == null || (!showBrowser.isChecked() && !Live.captcha)) {
            detachBrowser();
            return;
        }
        FrameLayout target = Live.captcha ? captchaBox : browserBox;
        WebView w = s.scraper.web;
        if (w.getParent() == target) {
            return;
        }
        if (w.getParent() instanceof ViewGroup) {
            ((ViewGroup) w.getParent()).removeView(w);
        }
        target.addView(w, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        if (Live.captcha) {
            w.requestFocus();
        }
    }

    private void detachBrowser() {
        boolean had = false;
        for (FrameLayout box : new FrameLayout[]{browserBox, captchaBox}) {
            if (box != null && box.getChildCount() > 0) {
                box.removeAllViews();
                had = true;
            }
        }
        ScraperService s = ScraperService.instance;
        if (had && s != null && s.scraper != null) {
            s.scraper.layoutOffscreen();
        }
    }

    /** Abre la pantalla de inicio automático de cada marca; si no existe, la información de la app. */
    private void openAutostart(String maker) {
        String[][] screens = {
                {"com.miui.securitycenter", "com.miui.permcenter.autostart.AutoStartManagementActivity"},
                {"com.huawei.systemmanager", "com.huawei.systemmanager.startupmgr.ui.StartupNormalAppListActivity"},
                {"com.huawei.systemmanager", "com.huawei.systemmanager.optimize.process.ProtectActivity"},
                {"com.coloros.safecenter", "com.coloros.safecenter.permission.startup.StartupAppListActivity"},
                {"com.oppo.safe", "com.oppo.safe.permission.startup.StartupAppListActivity"},
                {"com.vivo.permissionmanager", "com.vivo.permissionmanager.activity.BgStartUpManagerActivity"},
                {"com.iqoo.secure", "com.iqoo.secure.ui.phoneoptimize.AddWhiteListActivity"},
                {"com.oneplus.security", "com.oneplus.security.chainlaunch.view.ChainLaunchAppListActivity"},
                {"com.samsung.android.lool", "com.samsung.android.sm.battery.ui.BatteryActivity"},
                {"com.transsion.phonemaster", "com.cyin.himgr.autostart.AutoStartActivity"},
        };
        for (String[] sc : screens) {
            try {
                Intent i = new Intent().setComponent(new android.content.ComponentName(sc[0], sc[1])).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                startActivity(i);
                return;
            } catch (Exception ignored) {
                // Probar la siguiente.
            }
        }
        try {
            startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName())));
            toast("Busca «Inicio automático» o «Batería → Sin restricciones»");
        } catch (Exception e) {
            toast("Ábrelo en Ajustes → Apps → " + getString(R.string.app_name));
        }
    }

    private void askBattery() {
        try {
            Intent i = new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName()));
            startActivity(i);
        } catch (Exception e) {
            startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS));
        }
    }

    // ---------- Piezas de la interfaz ----------

    private int dp(int v) {
        return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics());
    }

    private TextView label(String text, int color, int sp) {
        TextView t = new TextView(this);
        t.setText(text);
        t.setTextColor(color);
        t.setTextSize(sp);
        t.setPadding(0, dp(4), 0, dp(4));
        return t;
    }

    private LinearLayout card(LinearLayout root) {
        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(16), dp(14), dp(16), dp(14));
        GradientDrawable g = new GradientDrawable();
        g.setColor(CARD);
        g.setCornerRadius(dp(12));
        g.setStroke(dp(1), Color.parseColor("#232634"));
        c.setBackground(g);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(14);
        root.addView(c, lp);
        return c;
    }

    private Button button(String text, boolean primary) {
        Button b = new Button(this);
        b.setText(primary ? text : text);
        b.setAllCaps(false);
        b.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        b.setTextColor(primary ? Color.BLACK : TEXT);
        GradientDrawable g = new GradientDrawable();
        g.setColor(primary ? YELLOW : Color.parseColor("#232634"));
        g.setCornerRadius(dp(8));
        b.setBackground(g);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(48));
        lp.topMargin = dp(10);
        b.setLayoutParams(lp);
        return b;
    }

    private GradientDrawable roundBg(int color) {
        GradientDrawable g = new GradientDrawable();
        g.setColor(color);
        g.setCornerRadius(dp(8));
        return g;
    }

    private EditText input(String hint, int variation) {
        EditText e = new EditText(this);
        e.setHint(hint);
        e.setSingleLine(true);
        e.setInputType(InputType.TYPE_CLASS_TEXT | variation);
        e.setTextColor(TEXT);
        e.setHintTextColor(MUTED);
        e.setTextSize(15);
        GradientDrawable g = new GradientDrawable();
        g.setColor(BG);
        g.setCornerRadius(dp(8));
        g.setStroke(dp(1), Color.parseColor("#2E3242"));
        e.setBackground(g);
        e.setPadding(dp(12), dp(10), dp(12), dp(10));
        return e;
    }

    private CheckBox check(String text) {
        CheckBox c = new CheckBox(this);
        c.setText(text);
        c.setTextColor(TEXT);
        c.setTextSize(14);
        c.setPadding(dp(4), dp(8), 0, dp(8));
        return c;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_LONG).show();
    }
}
