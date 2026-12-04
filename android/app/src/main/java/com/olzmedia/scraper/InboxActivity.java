package com.olzmedia.scraper;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Typeface;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** «Respuestas»: lo que te escribieron los clientes, como una bandeja de correo. */
public class InboxActivity extends Activity {

    private LinearLayout body;
    private View screen;
    private String filter = "all";

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(Ui.BG);
        body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 16), Ui.dp(this, 20), Ui.dp(this, 16), Ui.dp(this, 24));
        scroll.addView(body);
        screen = Nav.wrap(this, scroll, Nav.INBOX);
        setContentView(screen);
        body.addView(Ui.title(this, "Respuestas", 26));
        body.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
    }

    @Override
    protected void onResume() {
        super.onResume();
        load();
    }

    private void load() {
        if (Prefs.key(this).isEmpty()) {
            Ui.toast(this, "Primero conecta tu web en Inicio → Configuración.");
            return;
        }
        Ui.api(this, "inbox", Ui.json("filter", filter), this::render, e -> {
            body.removeAllViews();
            body.addView(Ui.title(this, "Respuestas", 26));
            body.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
        });
    }

    private void render(JSONObject r) {
        Live.unread = r.optInt("unread");
        Nav.update(screen);
        body.removeAllViews();
        body.addView(Ui.title(this, "Respuestas", 26));
        body.addView(Ui.label(this, "Lo que te escribieron los clientes por correo o desde el diagnóstico.", Ui.MUTED, 13));

        LinearLayout chips = new LinearLayout(this);
        chips.setPadding(0, Ui.dp(this, 10), 0, Ui.dp(this, 2));
        String[][] fs = {{"all", "Todas"}, {"unread", "Sin leer · " + r.optInt("unread")}};
        for (String[] f : fs) {
            TextView c = Ui.chip(this, f[1], f[0].equals(filter));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, -2);
            lp.rightMargin = Ui.dp(this, 8);
            c.setOnClickListener(v -> {
                filter = f[0];
                load();
            });
            chips.addView(c, lp);
        }
        body.addView(chips);

        LinearLayout list = Ui.card(this, body);
        JSONArray items = r.optJSONArray("items");
        if (items == null || items.length() == 0) {
            list.addView(Ui.label(this, "unread".equals(filter) ? "Todo leído. 👌" : "Todavía no te ha respondido nadie. Cuando lo hagan, sus correos aparecen aquí completos.", Ui.MUTED, 14));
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
            boolean unread = x.optInt("unread") > 0;
            LinearLayout row = new LinearLayout(this);
            row.setOrientation(LinearLayout.HORIZONTAL);
            row.setPadding(0, Ui.dp(this, 10), 0, Ui.dp(this, 10));
            TextView dot = Ui.label(this, unread ? "●" : " ", Ui.OK, 12);
            dot.setPadding(0, Ui.dp(this, 3), Ui.dp(this, 8), 0);
            row.addView(dot);
            LinearLayout col = new LinearLayout(this);
            col.setOrientation(LinearLayout.VERTICAL);
            LinearLayout top = new LinearLayout(this);
            TextView name = Ui.label(this, x.optString("name"), Ui.TEXT, 15);
            name.setTypeface(Typeface.DEFAULT, unread ? Typeface.BOLD : Typeface.NORMAL);
            name.setSingleLine(true);
            name.setPadding(0, 0, 0, 0);
            top.addView(name, new LinearLayout.LayoutParams(0, -2, 1f));
            TextView when = Ui.label(this, x.optString("when"), unread ? Ui.OK : Ui.MUTED, 12);
            when.setGravity(Gravity.END);
            when.setPadding(Ui.dp(this, 8), 0, 0, 0);
            top.addView(when);
            col.addView(top);
            TextView text = Ui.label(this, x.optString("text"), unread ? Ui.TEXT : Ui.MUTED, 13);
            text.setMaxLines(2);
            text.setEllipsize(android.text.TextUtils.TruncateAt.END);
            text.setPadding(0, Ui.dp(this, 2), 0, 0);
            col.addView(text);
            TextView st = Ui.label(this, x.optString("status"), ProspectsActivity.statusColor(x.optString("key")), 11);
            st.setPadding(0, Ui.dp(this, 2), 0, 0);
            col.addView(st);
            row.addView(col, new LinearLayout.LayoutParams(0, -2, 1f));
            int id = x.optInt("id");
            row.setOnClickListener(v -> startActivity(new Intent(this, ThreadActivity.class).putExtra("id", id)));
            list.addView(row);
        }
    }
}
