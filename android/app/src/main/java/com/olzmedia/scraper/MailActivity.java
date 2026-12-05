package com.olzmedia.scraper;

import android.app.Activity;
import android.graphics.Typeface;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** «Correos»: cuántos salieron hoy, quién los abrió, los próximos, y botones para enviar o pausar. */
public class MailActivity extends Activity {

    private LinearLayout body;
    private View screen;
    private JSONObject data;
    private String tab = "sent";
    private boolean busy;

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
        screen = Nav.wrap(this, scroll, Nav.MAIL);
        setContentView(screen);
        body.addView(Ui.title(this, "Correos", 26));
        body.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
    }

    @Override
    protected void onResume() {
        super.onResume();
        Nav.update(screen);
        load("");
    }

    private void load(String op) {
        if (Prefs.key(this).isEmpty()) {
            Ui.toast(this, "Primero conecta tu web en Inicio → Configuración.");
            return;
        }
        busy = true;
        Ui.api(this, "mail", Ui.json("op", op), r -> {
            busy = false;
            data = r;
            render();
            String msg = r.optString("msg");
            if (!msg.isEmpty()) {
                Ui.toast(this, msg);
            }
        }, e -> {
            busy = false;
            body.removeAllViews();
            body.addView(Ui.title(this, "Correos", 26));
            body.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
            Button retry = Ui.button(this, "Reintentar", Ui.LINE, Ui.TEXT);
            retry.setOnClickListener(v -> load(""));
            body.addView(retry);
        });
    }

    private void render() {
        body.removeAllViews();
        body.addView(Ui.title(this, "Correos", 26));
        JSONObject s = data.optJSONObject("send");
        if (s == null) {
            s = new JSONObject();
        }
        boolean paused = s.optBoolean("paused");

        LinearLayout st = Ui.card(this, body);
        TextView big = Ui.title(this, s.optInt("sent") + " / " + s.optInt("limit"), 34);
        big.setTextColor(paused ? Ui.RED : Ui.YELLOW);
        st.addView(big);
        st.addView(Ui.label(this, "enviados hoy · horario " + s.optString("hours"), Ui.MUTED, 13));
        TextView txt = Ui.label(this, s.optString("text"), paused ? Ui.RED : Ui.TEXT, 14);
        txt.setPadding(0, Ui.dp(this, 8), 0, 0);
        st.addView(txt);
        String extra = "";
        if (s.optInt("ready") > 0) {
            extra += s.optInt("ready") + " listos para salir";
        }
        if (s.optInt("later") > 0) {
            extra += (extra.isEmpty() ? "" : " · ") + s.optInt("later") + " programados";
        }
        if (s.optInt("approval") > 0) {
            extra += (extra.isEmpty() ? "" : " · ") + s.optInt("approval") + " esperan tu aprobación (en WordPress)";
        }
        if (!extra.isEmpty()) {
            st.addView(Ui.label(this, extra, Ui.CYAN, 13));
        }
        JSONArray boxes = s.optJSONArray("boxes");
        for (int i = 0; boxes != null && i < boxes.length(); i++) {
            JSONObject b = boxes.optJSONObject(i);
            if (b == null) {
                continue;
            }
            if (i == 0) {
                TextView bt = Ui.label(this, "Buzones", Ui.MUTED, 12);
                bt.setPadding(0, Ui.dp(this, 10), 0, 0);
                st.addView(bt);
            }
            boolean full = b.optInt("sent") >= b.optInt("cap");
            boolean paused = b.optBoolean("paused");
            String line = (paused ? "⛔ " : "● ") + b.optString("email") + "   " + b.optInt("sent") + "/" + b.optInt("cap") + (paused ? " · en pausa" : (full ? " · lleno hoy" : "")) + " · rebotes " + b.optDouble("bounces", 0) + " %";
            st.addView(Ui.label(this, line, paused ? Ui.RED : (full ? Ui.MUTED : Ui.TEXT), 13));
            if (paused) {
                st.addView(Ui.label(this, b.optString("reason"), Ui.MUTED, 12));
                Button rs = Ui.button(this, "Reanudar " + b.optString("email"), Ui.CARD2, Ui.OK);
                String key = b.optString("key");
                rs.setOnClickListener(v -> load("resume_box:" + key));
                st.addView(rs);
            }
        }
        Button now = Ui.button(this, "Enviar ahora", Ui.YELLOW, android.graphics.Color.BLACK);
        now.setOnClickListener(v -> {
            if (busy) {
                return;
            }
            now.setText("Enviando…");
            load("send_now");
        });
        Button pause = Ui.button(this, paused ? "Reanudar envíos" : "Pausar envíos", paused ? Ui.OK : Ui.LINE, paused ? android.graphics.Color.BLACK : Ui.TEXT);
        pause.setOnClickListener(v -> {
            if (!busy) {
                load(paused ? "resume" : "pause");
            }
        });
        st.addView(Ui.row(this, now, pause));

        // Pestañas
        String[][] tabs = {{"sent", "Enviados hoy"}, {"opens", "Los abrieron"}, {"next", "Próximos"}};
        HorizontalScrollView hs = new HorizontalScrollView(this);
        hs.setHorizontalScrollBarEnabled(false);
        LinearLayout chips = new LinearLayout(this);
        chips.setPadding(0, Ui.dp(this, 16), 0, Ui.dp(this, 4));
        hs.addView(chips);
        for (String[] t : tabs) {
            JSONArray arr = data.optJSONArray(t[0]);
            int n = arr == null ? 0 : arr.length();
            TextView c = Ui.chip(this, t[1] + " · " + n, t[0].equals(tab));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, -2);
            lp.rightMargin = Ui.dp(this, 8);
            c.setOnClickListener(v -> {
                tab = t[0];
                render();
            });
            chips.addView(c, lp);
        }
        body.addView(hs);

        LinearLayout list = Ui.card(this, body);
        JSONArray rows = data.optJSONArray(tab);
        if (rows == null || rows.length() == 0) {
            String empty = "sent".equals(tab) ? "Todavía no sale ningún correo hoy." : ("opens".equals(tab) ? "Nadie ha abierto un correo en los últimos 3 días." : "No hay correos programados.");
            list.addView(Ui.label(this, empty, Ui.MUTED, 14));
            return;
        }
        for (int i = 0; i < rows.length(); i++) {
            JSONObject r = rows.optJSONObject(i);
            if (r == null) {
                continue;
            }
            int opens = r.optInt("opens");
            String right = "next".equals(tab) ? "" : (opens > 0 ? "📬 " + opens : "sin abrir");
            String sub = r.optString("when") + " · " + (r.optInt("step") > 1 ? "Seguimiento · " : "") + r.optString("subject");
            LinearLayout row = Ui.listRow(this, r.optString("name"), sub, right, opens > 0 ? Ui.OK : Ui.MUTED);
            int id = r.optInt("id");
            row.setOnClickListener(v -> Ui.openProspect(this, id));
            if (i > 0) {
                list.addView(Ui.divider(this));
            }
            list.addView(row);
        }
        TextView hint = Ui.label(this, "Toca un negocio para ver su ficha.", Ui.MUTED, 12);
        hint.setTypeface(Typeface.DEFAULT, Typeface.ITALIC);
        body.addView(hint);
    }
}
