package com.olzmedia.scraper;

import android.app.Activity;
import android.os.Bundle;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Informe de los últimos 7 días: números, qué campañas responden y qué hacer. */
public class ReportActivity extends Activity {

    private LinearLayout body;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(Ui.BG);
        body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 24));
        scroll.addView(body);
        setContentView(Nav.wrap(this, scroll, -1));
        body.addView(Ui.label(this, "Preparando el informe…", Ui.MUTED, 14));
        Ui.api(this, "report", null, this::render, e -> {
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

    private LinearLayout tile(String v, String l, int c) {
        LinearLayout t = new LinearLayout(this);
        t.setOrientation(LinearLayout.VERTICAL);
        t.setPadding(Ui.dp(this, 12), Ui.dp(this, 10), Ui.dp(this, 12), Ui.dp(this, 10));
        t.setBackground(Ui.round(this, Ui.CARD2, 10, 0));
        TextView a = Ui.title(this, v, 20);
        a.setTextColor(c);
        a.setPadding(0, 0, 0, 0);
        t.addView(a);
        TextView b = Ui.label(this, l, Ui.MUTED, 12);
        b.setPadding(0, 0, 0, 0);
        t.addView(b);
        return t;
    }

    private void render(JSONObject r) {
        body.removeAllViews();
        body.addView(back());
        body.addView(Ui.title(this, "Informe semanal", 24));
        body.addView(Ui.label(this, "Del " + r.optString("from") + " al " + r.optString("to"), Ui.MUTED, 14));

        JSONObject t = r.optJSONObject("totals");
        if (t != null) {
            LinearLayout k = Ui.card(this, body);
            k.addView(Ui.row(this, tile(String.valueOf(t.optInt("enviados")), "correos", Ui.YELLOW), tile(String.valueOf(t.optInt("abiertos")), "abiertos", Ui.CYAN), tile(String.valueOf(t.optInt("whatsapp")), "WhatsApp", Ui.GREEN)));
            k.addView(Ui.row(this, tile(String.valueOf(t.optInt("respuestas")), "respuestas", Ui.OK), tile(String.valueOf(t.optInt("llamadas")), "llamadas", Ui.TEXT), tile(String.valueOf(t.optInt("propuestas")), "propuestas", Ui.TEXT)));
            k.addView(Ui.row(this, tile(String.valueOf(t.optInt("aceptadas")), "aceptadas", Ui.YELLOW), tile(String.valueOf(t.optInt("clientes")), "clientes", Ui.OK), tile(r.optString("won"), "vendido", Ui.OK)));
        }

        JSONArray tips = r.optJSONArray("tips");
        if (tips != null && tips.length() > 0) {
            LinearLayout q = Ui.card(this, body);
            q.addView(Ui.title(this, "Qué hacer", 16));
            for (int i = 0; i < tips.length(); i++) {
                TextView tip = Ui.label(this, "→ " + tips.optString(i), Ui.TEXT, 14);
                tip.setPadding(0, Ui.dp(this, 6), 0, Ui.dp(this, 2));
                q.addView(tip);
            }
        }

        JSONArray camps = r.optJSONArray("campaigns");
        if (camps != null && camps.length() > 0) {
            LinearLayout c = Ui.card(this, body);
            c.addView(Ui.title(this, "Campañas (60 días)", 16));
            c.addView(Ui.label(this, "El teléfono busca primero en las que más responden.", Ui.MUTED, 12));
            for (int i = 0; i < camps.length(); i++) {
                JSONObject x = camps.optJSONObject(i);
                if (x == null) {
                    continue;
                }
                int rate = x.optInt("rate");
                TextView n = Ui.label(this, x.optString("name") + " — " + rate + " % (" + x.optInt("replies") + " de " + x.optInt("sent") + ")", rate > 0 ? Ui.TEXT : Ui.MUTED, 14);
                n.setPadding(0, Ui.dp(this, 8), 0, Ui.dp(this, 2));
                c.addView(n);
                android.widget.ProgressBar pb = new android.widget.ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
                pb.setMax(20);
                pb.setProgress(Math.min(20, rate));
                pb.setProgressTintList(android.content.res.ColorStateList.valueOf(rate > 0 ? Ui.OK : Ui.RED));
                c.addView(pb, new LinearLayout.LayoutParams(-1, Ui.dp(this, 6)));
            }
        }

        JSONArray ab = r.optJSONArray("ab");
        if (ab != null && ab.length() > 0) {
            LinearLayout a = Ui.card(this, body);
            a.addView(Ui.title(this, "Asuntos A/B (se abren)", 16));
            for (int i = 0; i < ab.length(); i++) {
                JSONObject x = ab.optJSONObject(i);
                if (x != null) {
                    a.addView(Ui.label(this, x.optString("label") + ": A " + x.optInt("a") + " % · B " + x.optInt("b") + " %", Ui.TEXT, 14));
                }
            }
        }
    }
}
