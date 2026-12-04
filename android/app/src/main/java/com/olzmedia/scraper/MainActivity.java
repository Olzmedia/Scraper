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
        word.setText("  olz.media");
        word.setTextColor(TEXT);
        word.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        word.setTextSize(16);
        brand.addView(word);
        root.addView(brand);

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
            startActivity(new Intent(this, TodayActivity.class));
        });
        td.addView(todayBtn);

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

        // Verificación de Google (captcha) que el usuario puede resolver
        captchaCard = card(root);
        TextView ct = label("Google pide verificación", YELLOW, 17);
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
        site = input("https://olzmedia.com", InputType.TYPE_TEXT_VARIATION_URI);
        site.setText(Prefs.site(this));
        cn.addView(site);
        cn.addView(label("Clave del teléfono (WordPress → OLZ Prospectos → Teléfono)", TEXT, 14));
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
        setContentView(scroll);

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
        Prefs.setEnabled(this, true);
        showSettings(false);
        if (ScraperService.instance != null) {
            stopService(new Intent(this, ScraperService.class));
        }
        h.postDelayed(() -> ScraperService.start(this), 400);
        toast("Guardado. Conectando…");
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

    private void refresh() {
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
