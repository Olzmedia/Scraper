package com.olzmedia.scraper;

import android.app.Activity;
import android.os.Bundle;
import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** «Negocios»: buscar cualquier negocio y ver cada etapa de ventas. */
public class ProspectsActivity extends Activity {

    private LinearLayout chips;
    private LinearLayout list;
    private TextView info;
    private EditText search;
    private View screen;
    private String filter = "";
    private int seq;
    private final Runnable doSearch = this::load;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        if (getIntent() != null && getIntent().hasExtra("filter")) {
            filter = getIntent().getStringExtra("filter");
        }
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(Ui.BG);
        LinearLayout body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 16), Ui.dp(this, 20), Ui.dp(this, 16), Ui.dp(this, 24));
        scroll.addView(body);
        body.addView(Ui.title(this, "Negocios", 26));
        info = Ui.label(this, "", Ui.MUTED, 13);
        body.addView(info);

        search = new EditText(this);
        search.setHint("Buscar por nombre, ciudad, teléfono o correo");
        search.setSingleLine(true);
        search.setInputType(InputType.TYPE_CLASS_TEXT);
        search.setImeOptions(EditorInfo.IME_ACTION_SEARCH);
        search.setTextColor(Ui.TEXT);
        search.setHintTextColor(Ui.MUTED);
        search.setTextSize(15);
        search.setBackground(Ui.round(this, Ui.CARD, 10, Ui.LINE));
        search.setPadding(Ui.dp(this, 14), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 12));
        LinearLayout.LayoutParams sl = new LinearLayout.LayoutParams(-1, -2);
        sl.topMargin = Ui.dp(this, 10);
        body.addView(search, sl);
        search.addTextChangedListener(new TextWatcher() {
            @Override
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            @Override
            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            @Override
            public void afterTextChanged(Editable s) {
                Ui.MAIN.removeCallbacks(doSearch);
                Ui.MAIN.postDelayed(doSearch, 450);
            }
        });

        HorizontalScrollView hs = new HorizontalScrollView(this);
        hs.setHorizontalScrollBarEnabled(false);
        chips = new LinearLayout(this);
        chips.setPadding(0, Ui.dp(this, 12), 0, Ui.dp(this, 2));
        hs.addView(chips);
        body.addView(hs);

        LinearLayout card = Ui.card(this, body);
        list = card;
        list.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
        screen = Nav.wrap(this, scroll, Nav.BUSINESS);
        setContentView(screen);
    }

    @Override
    protected void onNewIntent(android.content.Intent intent) {
        super.onNewIntent(intent);
        if (intent != null && intent.hasExtra("filter")) {
            filter = intent.getStringExtra("filter");
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        Nav.update(screen);
        load();
    }

    private void load() {
        if (Prefs.key(this).isEmpty()) {
            Ui.toast(this, "Primero conecta tu web en Inicio → Configuración.");
            return;
        }
        final int my = ++seq;
        Ui.api(this, "prospects", Ui.json("q", search.getText().toString(), "filter", filter), r -> {
            if (my == seq) {
                render(r);
            }
        }, e -> {
            if (my == seq) {
                list.removeAllViews();
                list.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
            }
        });
    }

    private void render(JSONObject r) {
        info.setText("En juego (propuestas y negociación): " + r.optString("pipeline"));
        chips.removeAllViews();
        JSONArray fs = r.optJSONArray("filters");
        for (int i = 0; fs != null && i < fs.length(); i++) {
            JSONObject f = fs.optJSONObject(i);
            if (f == null) {
                continue;
            }
            String key = f.optString("key");
            TextView c = Ui.chip(this, f.optString("label") + " " + f.optInt("n"), key.equals(filter));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, -2);
            lp.rightMargin = Ui.dp(this, 8);
            c.setOnClickListener(v -> {
                filter = key;
                load();
            });
            chips.addView(c, lp);
        }
        list.removeAllViews();
        JSONArray items = r.optJSONArray("items");
        if (items == null || items.length() == 0) {
            list.addView(Ui.label(this, "No hay negocios con ese filtro.", Ui.MUTED, 14));
            return;
        }
        for (int i = 0; i < items.length(); i++) {
            JSONObject p = items.optJSONObject(i);
            if (p == null) {
                continue;
            }
            String right = p.optString("value").isEmpty() ? p.optString("status") : p.optString("value");
            String sub = p.optString("place") + (p.optString("value").isEmpty() ? "" : " · " + p.optString("status"));
            LinearLayout row = Ui.listRow(this, p.optString("name"), sub, right, statusColor(p.optString("key")));
            int id = p.optInt("id");
            row.setOnClickListener(v -> Ui.openProspect(this, id));
            if (i > 0) {
                list.addView(Ui.divider(this));
            }
            list.addView(row);
        }
    }

    static int statusColor(String key) {
        switch (key) {
            case "cliente":
                return Ui.OK;
            case "respondio":
            case "propuesta":
            case "negociando":
                return Ui.YELLOW;
            case "perdido":
            case "descartado":
            case "baja":
            case "rebote":
                return Ui.RED;
            default:
                return Ui.MUTED;
        }
    }
}
