package com.olzmedia.scraper;

import android.app.Activity;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Ficha de un negocio: contactarlo, moverlo de etapa, notas, correos e historial. */
public class ProspectActivity extends Activity {

    private LinearLayout body;
    private int id;
    private JSONObject data;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        id = getIntent().getIntExtra("id", 0);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(Ui.BG);
        body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 28));
        scroll.addView(body);
        setContentView(Nav.wrap(this, scroll, -1));
        body.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
        load("", null);
    }

    private void load(String op, JSONObject extra) {
        JSONObject b = extra == null ? new JSONObject() : extra;
        try {
            b.put("id", id);
            b.put("op", op);
        } catch (Exception ignored) {
            // Claves fijas.
        }
        Ui.api(this, "prospect", b, r -> {
            data = r;
            render();
            if (!r.optString("msg").isEmpty()) {
                Ui.toast(this, r.optString("msg"));
            }
        }, e -> {
            if (data == null) {
                body.removeAllViews();
                body.addView(back());
                body.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
            } else {
                Ui.toast(this, e);
            }
        });
    }

    private TextView back() {
        TextView t = Ui.label(this, "‹ Volver", Ui.MUTED, 14);
        t.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 8));
        t.setOnClickListener(v -> finish());
        return t;
    }

    private void render() {
        JSONObject d = data;
        body.removeAllViews();
        body.addView(back());
        String key = d.optString("key");
        TextView st = Ui.chip(this, d.optString("status") + (d.optString("value").isEmpty() ? "" : " · " + d.optString("value")), false);
        st.setTextColor(ProspectsActivity.statusColor(key) == Ui.MUTED ? Ui.TEXT : ProspectsActivity.statusColor(key));
        LinearLayout sr = new LinearLayout(this);
        sr.addView(st);
        body.addView(sr);
        TextView name = Ui.title(this, d.optString("name"), 24);
        name.setPadding(0, Ui.dp(this, 8), 0, 0);
        body.addView(name);
        String place = d.optString("place") + (d.optString("rating").isEmpty() ? "" : " · " + d.optString("rating"));
        if (!place.trim().isEmpty()) {
            body.addView(Ui.label(this, place, Ui.MUTED, 14));
        }
        String contact = (d.optString("phone") + "   " + d.optString("email")).trim();
        if (!contact.isEmpty()) {
            body.addView(Ui.label(this, contact, Ui.CYAN, 14));
        }

        // Conversación
        if (d.optInt("thread") > 0 || !d.optString("email").isEmpty()) {
            Button th = Ui.button(this, d.optInt("thread") > 0 ? "✉ Ver conversación (" + d.optInt("thread") + (d.optInt("thread") == 1 ? " respuesta)" : " respuestas)") : "✉ Ver correos y escribirle", Ui.CARD2, Ui.OK);
            th.setOnClickListener(v -> startActivity(new android.content.Intent(this, ThreadActivity.class).putExtra("id", id)));
            body.addView(th);
        }

        // Contactar
        LinearLayout c = Ui.card(this, body);
        Button wa = d.optString("wa").isEmpty() ? null : Ui.button(this, "WhatsApp", Ui.GREEN, Color.WHITE);
        Button tel = d.optString("tel").isEmpty() ? null : Ui.button(this, "Llamar", Ui.LINE, Ui.TEXT);
        Button mail = d.optString("mailto").isEmpty() ? null : Ui.button(this, "Correo", Ui.LINE, Ui.TEXT);
        if (wa != null) {
            wa.setOnClickListener(v -> {
                Ui.open(this, d.optString("wa"));
                Ui.api(this, "contact", Ui.json("op", "wa_log", "id", id, "why", "desde la ficha"), r -> { }, e -> { });
            });
        }
        if (tel != null) {
            tel.setOnClickListener(v -> Ui.open(this, d.optString("tel")));
        }
        if (mail != null) {
            mail.setOnClickListener(v -> Ui.open(this, d.optString("mailto")));
        }
        if (wa == null && tel == null && mail == null) {
            c.addView(Ui.label(this, "Este negocio no tiene teléfono ni correo.", Ui.MUTED, 14));
        } else {
            c.addView(Ui.row(this, wa, tel, mail));
        }
        Button diag = d.optString("audit").isEmpty() ? null : Ui.button(this, "Diagnóstico" + (d.optInt("views") > 0 ? " · 👀 " + d.optInt("views") : ""), Ui.CARD2, Ui.TEXT);
        if (diag != null) {
            diag.setOnClickListener(v -> Ui.open(this, d.optString("audit")));
        }
        JSONObject prop = d.optJSONObject("proposal");
        Button pv = null;
        if (prop != null) {
            pv = Ui.button(this, (prop.optBoolean("accepted") ? "🎉 Aceptada" : "Propuesta") + (prop.optInt("views") > 0 ? " · 👀 " + prop.optInt("views") : ""), Ui.CARD2, Ui.YELLOW);
            pv.setOnClickListener(v -> Ui.open(this, prop.optString("url")));
        }
        c.addView(Ui.row(this, diag, pv));
        if (d.optInt("views") > 0 || (prop != null && prop.optInt("views") > 0)) {
            TextView mine = Ui.label(this, "¿Esas vistas fueron tuyas? Ponerlas en cero", Ui.MUTED, 12);
            mine.setPadding(0, Ui.dp(this, 8), 0, 0);
            mine.setOnClickListener(v -> Proposals.dialog(this).setTitle("Poner las vistas en cero")
                    .setMessage("Úsalo si fuiste tú quien abrió el diagnóstico o la propuesta. Desde ahora tus visitas no cuentan.")
                    .setPositiveButton("Poner en cero", (x, y) -> load("reset_views", null))
                    .setNegativeButton("Cancelar", null).show());
            c.addView(mine);
        }
        if (d.optBoolean("propose")) {
            Button np = Ui.button(this, prop == null ? "Crear propuesta" : "Nueva propuesta", Color.parseColor("#2A2410"), Ui.YELLOW);
            np.setOnClickListener(v -> Proposals.create(this, id, d.optString("name"), d.optJSONArray("packages"), () -> load("", null)));
            c.addView(np);
        }
        if (prop != null) {
            c.addView(Ui.label(this, prop.optString("package") + " · " + prop.optString("price"), Ui.MUTED, 13));
        }

        // Etapa
        LinearLayout e = Ui.card(this, body);
        e.addView(Ui.title(this, "Etapa de venta", 15));
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);
        LinearLayout line = null;
        JSONArray stages = d.optJSONArray("stages");
        for (int i = 0; stages != null && i < stages.length(); i++) {
            JSONObject s = stages.optJSONObject(i);
            if (s == null) {
                continue;
            }
            if (i % 3 == 0) {
                line = new LinearLayout(this);
                wrap.addView(line);
            }
            TextView chip = Ui.chip(this, s.optString("label"), s.optBoolean("on"));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, -2, 1f);
            lp.topMargin = Ui.dp(this, 8);
            lp.rightMargin = Ui.dp(this, 6);
            String sk = s.optString("key");
            String sl = s.optString("label");
            chip.setOnClickListener(v -> move(sk, sl));
            line.addView(chip, lp);
        }
        e.addView(wrap);

        // Llamada agendada
        JSONObject call = d.optJSONObject("call");
        if (call != null) {
            LinearLayout cc = Ui.card(this, body);
            TextView ct = Ui.title(this, "📅 Llamada: " + call.optString("when"), 15);
            ct.setTextColor(Ui.YELLOW);
            cc.addView(ct);
            if (!call.optString("note").isEmpty()) {
                cc.addView(Ui.label(this, "«" + call.optString("note") + "»", Ui.TEXT, 14));
            }
            Button gc = Ui.button(this, "Agregar a mi calendario", Ui.CARD2, Ui.TEXT);
            gc.setOnClickListener(v -> Ui.open(this, call.optString("gcal")));
            cc.addView(gc);
        }

        // Recordarme
        LinearLayout rm = Ui.card(this, body);
        rm.addView(Ui.title(this, "Recordarme", 15));
        JSONObject rem = d.optJSONObject("remind");
        if (rem != null) {
            TextView rt = Ui.label(this, "⏰ " + rem.optString("when") + (rem.optString("note").isEmpty() ? "" : " · " + rem.optString("note")), rem.optBoolean("due") ? Ui.YELLOW : Ui.TEXT, 14);
            rm.addView(rt);
            Button off = Ui.button(this, "Quitar recordatorio", Ui.LINE, Ui.TEXT);
            off.setOnClickListener(v -> load("unremind", null));
            rm.addView(off);
        } else {
            rm.addView(Ui.label(this, "Te sale en «Contactar hoy» y te suena el teléfono a esa hora.", Ui.MUTED, 13));
        }
        EditText rnote = new EditText(this);
        rnote.setHint("Qué hacer (opcional): llamar para cerrar");
        rnote.setSingleLine(true);
        rnote.setTextColor(Ui.TEXT);
        rnote.setHintTextColor(Ui.MUTED);
        rnote.setBackground(Ui.round(this, Ui.BG, 8, Ui.LINE));
        rnote.setPadding(Ui.dp(this, 12), Ui.dp(this, 10), Ui.dp(this, 12), Ui.dp(this, 10));
        LinearLayout.LayoutParams rnl = new LinearLayout.LayoutParams(-1, -2);
        rnl.topMargin = Ui.dp(this, 8);
        rm.addView(rnote, rnl);
        String[][] whens = {{"1h", "En 1 hora"}, {"manana", "Mañana 9 a. m."}, {"3d", "En 3 días"}, {"7d", "En 1 semana"}};
        LinearLayout wl = null;
        for (int i = 0; i < whens.length; i++) {
            if (i % 2 == 0) {
                wl = new LinearLayout(this);
                rm.addView(wl);
            }
            TextView ch = Ui.chip(this, whens[i][1], false);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, -2, 1f);
            lp.topMargin = Ui.dp(this, 8);
            lp.rightMargin = Ui.dp(this, 6);
            String w = whens[i][0];
            ch.setOnClickListener(v -> load("remind", Ui.json("when", w, "note", rnote.getText().toString())));
            wl.addView(ch, lp);
        }

        // Nota
        LinearLayout n = Ui.card(this, body);
        n.addView(Ui.title(this, "Notas", 15));
        EditText note = new EditText(this);
        note.setHint("Ej.: llamar el lunes, quiere tienda en línea");
        note.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        note.setTextColor(Ui.TEXT);
        note.setHintTextColor(Ui.MUTED);
        note.setBackground(Ui.round(this, Ui.BG, 8, Ui.LINE));
        note.setPadding(Ui.dp(this, 12), Ui.dp(this, 10), Ui.dp(this, 12), Ui.dp(this, 10));
        n.addView(note);
        Button save = Ui.button(this, "Guardar nota", Ui.LINE, Ui.TEXT);
        save.setOnClickListener(v -> {
            String t = note.getText().toString().trim();
            if (t.isEmpty()) {
                Ui.toast(this, "Escribe la nota.");
                return;
            }
            load("note", Ui.json("text", t));
        });
        n.addView(save);
        String notes = d.optString("notes").trim();
        if (!notes.isEmpty()) {
            TextView nt = Ui.label(this, notes, Ui.MUTED, 13);
            nt.setMaxLines(8);
            nt.setPadding(0, Ui.dp(this, 8), 0, 0);
            n.addView(nt);
        }

        // Correos
        JSONArray mails = d.optJSONArray("mails");
        if (mails != null && mails.length() > 0) {
            LinearLayout m = Ui.card(this, body);
            m.addView(Ui.title(this, "Correos", 15));
            for (int i = 0; i < mails.length(); i++) {
                JSONObject x = mails.optJSONObject(i);
                if (x == null) {
                    continue;
                }
                TextView s = Ui.label(this, x.optString("subject"), Ui.TEXT, 14);
                s.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
                s.setPadding(0, Ui.dp(this, 8), 0, 0);
                m.addView(s);
                String status = x.optString("status");
                m.addView(Ui.label(this, x.optString("when") + " · " + status, status.startsWith("Abierto") ? Ui.OK : Ui.MUTED, 13));
            }
        }

        // Historial
        JSONArray ev = d.optJSONArray("events");
        if (ev != null && ev.length() > 0) {
            LinearLayout h = Ui.card(this, body);
            h.addView(Ui.title(this, "Historial", 15));
            for (int i = 0; i < ev.length(); i++) {
                JSONObject x = ev.optJSONObject(i);
                if (x == null) {
                    continue;
                }
                LinearLayout r = new LinearLayout(this);
                r.setPadding(0, Ui.dp(this, 6), 0, Ui.dp(this, 6));
                TextView ic = Ui.label(this, x.optString("icon"), Ui.TEXT, 15);
                ic.setPadding(0, 0, Ui.dp(this, 10), 0);
                r.addView(ic);
                LinearLayout col = new LinearLayout(this);
                col.setOrientation(LinearLayout.VERTICAL);
                TextView tx = Ui.label(this, x.optString("text"), Ui.TEXT, 14);
                tx.setPadding(0, 0, 0, 0);
                col.addView(tx);
                TextView wh = Ui.label(this, x.optString("when"), Ui.MUTED, 12);
                wh.setPadding(0, 0, 0, 0);
                col.addView(wh);
                r.addView(col, new LinearLayout.LayoutParams(0, -2, 1f));
                h.addView(r);
            }
        }
    }

    private void move(String stage, String label) {
        boolean money = "propuesta".equals(stage) || "negociando".equals(stage) || "cliente".equals(stage);
        if (!money) {
            Proposals.dialog(this).setTitle("¿Mover a «" + label + "»?")
                    .setMessage("perdido".equals(stage) ? "Se detienen sus correos automáticos." : "Se detienen sus correos automáticos y queda en Ventas.")
                    .setPositiveButton("Mover", (x, y) -> load("move", Ui.json("stage", stage)))
                    .setNegativeButton("Cancelar", null).show();
            return;
        }
        EditText v = new EditText(this);
        v.setInputType(InputType.TYPE_CLASS_NUMBER);
        v.setHint("Valor (opcional)");
        String cur = data.optString("value").replace("$", "");
        v.setText(cur);
        LinearLayout f = new LinearLayout(this);
        f.setPadding(Ui.dp(this, 20), Ui.dp(this, 8), Ui.dp(this, 20), 0);
        f.addView(v, new LinearLayout.LayoutParams(-1, -2));
        Proposals.dialog(this).setTitle("Mover a «" + label + "»")
                .setMessage("¿Por cuánto es el negocio?")
                .setView(f)
                .setPositiveButton("Mover", (x, y) -> load("move", Ui.json("stage", stage, "value", v.getText().toString())))
                .setNegativeButton("Cancelar", null).show();
    }
}
