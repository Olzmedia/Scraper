package com.olzmedia.scraper;

import android.app.Activity;
import android.os.Bundle;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Quién hay detrás de cada número: los que abrieron, respondieron, a quién le escribiste por WhatsApp… */
public class MetricActivity extends Activity {

    private LinearLayout body;
    private String metric;
    private String period;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        metric = getIntent().getStringExtra("metric");
        period = getIntent().getStringExtra("period");
        if (period == null) {
            period = "today";
        }
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(Ui.BG);
        body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 24));
        scroll.addView(body);
        setContentView(Nav.wrap(this, scroll, -1));
        body.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
    }

    @Override
    protected void onResume() {
        super.onResume();
        load();
    }

    private void load() {
        Ui.api(this, "metric", Ui.json("metric", metric, "period", period), this::render, e -> {
            body.removeAllViews();
            body.addView(back());
            body.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
        });
    }

    private TextView back() {
        TextView t = Ui.label(this, "‹ Volver", Ui.MUTED, 14);
        t.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 8));
        t.setOnClickListener(v -> finish());
        return t;
    }

    private void render(JSONObject r) {
        body.removeAllViews();
        body.addView(back());
        body.addView(Ui.title(this, r.optString("title"), 24));
        body.addView(Ui.label(this, r.optInt("count") + (r.optInt("count") == 1 ? " negocio" : " negocios") + " · " + r.optString("period"), Ui.MUTED, 14));

        LinearLayout chips = new LinearLayout(this);
        chips.setPadding(0, Ui.dp(this, 10), 0, Ui.dp(this, 2));
        String[][] ps = {{"today", "Hoy"}, {"yesterday", "Ayer"}, {"week", "7 días"}};
        for (String[] p : ps) {
            TextView c = Ui.chip(this, p[1], p[0].equals(period));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, -2, 1f);
            lp.rightMargin = Ui.dp(this, 8);
            c.setOnClickListener(v -> {
                period = p[0];
                load();
            });
            chips.addView(c, lp);
        }
        body.addView(chips);

        LinearLayout list = Ui.card(this, body);
        JSONArray items = r.optJSONArray("items");
        if (items == null || items.length() == 0) {
            list.addView(Ui.label(this, "No hay nada en este periodo.", Ui.MUTED, 14));
            return;
        }
        for (int i = 0; i < items.length(); i++) {
            JSONObject x = items.optJSONObject(i);
            if (x == null) {
                continue;
            }
            if (i > 0) {
                list.addView(Ui.divider(this));
            }
            String info = x.optString("info");
            String sub = x.optString("when") + (info.isEmpty() ? "" : " · " + info) + " · " + x.optString("status");
            String right = x.optInt("times") > 1 ? "×" + x.optInt("times") : "";
            LinearLayout row = Ui.listRow(this, x.optString("name"), sub, right, Ui.YELLOW);
            int id = x.optInt("id");
            row.setOnClickListener(v -> Ui.openProspect(this, id));
            list.addView(row);
            if (x.optBoolean("undo")) {
                Button undo = Ui.button(this, "Lo marqué por error: volver a la lista", Ui.CARD2, Ui.TEXT);
                undo.setTextSize(13);
                LinearLayout.LayoutParams ul = new LinearLayout.LayoutParams(-1, -2);
                ul.bottomMargin = Ui.dp(this, 8);
                undo.setLayoutParams(ul);
                String name = x.optString("name");
                undo.setOnClickListener(v -> Proposals.dialog(this).setTitle("¿Deshacer el WhatsApp?")
                        .setMessage(name + " vuelve a «Contactar hoy» si todavía no le habías escrito.")
                        .setPositiveButton("Deshacer", (a, b) -> Ui.api(this, "contact", Ui.json("op", "wa_undo", "id", id), rr -> {
                            Ui.toast(this, "Listo.");
                            load();
                        }, e -> Ui.toast(this, "No se pudo: " + e)))
                        .setNegativeButton("Cancelar", null).show());
                list.addView(undo);
            }
        }
    }
}
