package com.olzmedia.scraper;

import android.app.Activity;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.net.URLEncoder;

/** Conversación con un cliente: tus correos, sus respuestas completas y tu respuesta desde aquí. */
public class ThreadActivity extends Activity {

    private int id;
    private LinearLayout head;
    private LinearLayout msgs;
    private ScrollView scroll;
    private LinearLayout chips;
    private EditText input;
    private Button sendMail;
    private Button sendWa;
    private JSONObject data;
    private boolean sending;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Ui.BG);
        getWindow().setNavigationBarColor(Ui.BG);
        id = getIntent().getIntExtra("id", 0);

        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setBackgroundColor(Ui.BG);

        head = new LinearLayout(this);
        head.setOrientation(LinearLayout.VERTICAL);
        head.setPadding(Ui.dp(this, 16), Ui.dp(this, 12), Ui.dp(this, 16), Ui.dp(this, 6));
        page.addView(head);

        scroll = new ScrollView(this);
        msgs = new LinearLayout(this);
        msgs.setOrientation(LinearLayout.VERTICAL);
        msgs.setPadding(Ui.dp(this, 12), 0, Ui.dp(this, 12), Ui.dp(this, 12));
        scroll.addView(msgs);
        page.addView(scroll, new LinearLayout.LayoutParams(-1, 0, 1f));

        // Para responder
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setBackgroundColor(Color.parseColor("#0E1016"));
        box.setPadding(Ui.dp(this, 12), Ui.dp(this, 6), Ui.dp(this, 12), Ui.dp(this, 8));
        HorizontalScrollView hs = new HorizontalScrollView(this);
        hs.setHorizontalScrollBarEnabled(false);
        chips = new LinearLayout(this);
        hs.addView(chips);
        box.addView(hs);
        input = new EditText(this);
        input.setHint("Escribe tu respuesta…");
        input.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        input.setMaxLines(5);
        input.setTextColor(Ui.TEXT);
        input.setHintTextColor(Ui.MUTED);
        input.setTextSize(15);
        input.setBackground(Ui.round(this, Ui.CARD, 10, Ui.LINE));
        input.setPadding(Ui.dp(this, 12), Ui.dp(this, 10), Ui.dp(this, 12), Ui.dp(this, 10));
        LinearLayout.LayoutParams il = new LinearLayout.LayoutParams(-1, -2);
        il.topMargin = Ui.dp(this, 6);
        box.addView(input, il);
        sendMail = Ui.button(this, "Enviar por correo", Ui.YELLOW, Color.BLACK);
        sendWa = Ui.button(this, "Por WhatsApp", Ui.GREEN, Color.WHITE);
        sendMail.setOnClickListener(v -> send());
        sendWa.setOnClickListener(v -> viaWhatsApp());
        box.addView(Ui.row(this, sendMail, sendWa));
        page.addView(box);

        setContentView(Nav.wrap(this, page, -1));
        msgs.addView(Ui.label(this, "Cargando…", Ui.MUTED, 14));
        load(null);
    }

    private void load(JSONObject body) {
        JSONObject b = body == null ? Ui.json("id", id) : body;
        Ui.api(this, "thread", b, r -> {
            sending = false;
            sendMail.setText("Enviar por correo");
            if (body != null) {
                input.setText("");
                Ui.toast(this, "Respuesta enviada.");
            }
            data = r;
            Live.unread = r.optInt("unread", Live.unread);
            render();
        }, e -> {
            sending = false;
            sendMail.setText("Enviar por correo");
            if (data == null) {
                msgs.removeAllViews();
                msgs.addView(Ui.label(this, "No se pudo cargar: " + e, Ui.RED, 14));
            } else {
                Ui.toast(this, "No se pudo enviar: " + e);
            }
        });
    }

    private void render() {
        JSONObject d = data;
        head.removeAllViews();
        TextView back = Ui.label(this, "‹ Volver", Ui.MUTED, 14);
        back.setOnClickListener(v -> finish());
        head.addView(back);
        TextView name = Ui.title(this, d.optString("name") + "  ›", 20);
        name.setOnClickListener(v -> Ui.openProspect(this, id));
        head.addView(name);
        head.addView(Ui.label(this, d.optString("status") + (d.optString("email").isEmpty() ? "" : " · " + d.optString("email")), Ui.MUTED, 13));
        Button wa = d.optString("wa").isEmpty() ? null : Ui.button(this, "WhatsApp", Ui.CARD2, Ui.GREEN);
        Button tel = d.optString("tel").isEmpty() ? null : Ui.button(this, "Llamar", Ui.CARD2, Ui.TEXT);
        Button ficha = Ui.button(this, "Ficha", Ui.CARD2, Ui.TEXT);
        if (wa != null) {
            wa.setOnClickListener(v -> {
                Ui.open(this, d.optString("wa"));
                Ui.api(this, "contact", Ui.json("op", "wa_log", "id", id, "why", "desde la conversación"), r -> { }, e -> { });
            });
        }
        if (tel != null) {
            tel.setOnClickListener(v -> Ui.open(this, d.optString("tel")));
        }
        ficha.setOnClickListener(v -> Ui.openProspect(this, id));
        head.addView(Ui.row(this, wa, tel, ficha));

        msgs.removeAllViews();
        JSONArray list = d.optJSONArray("messages");
        if (list == null || list.length() == 0) {
            msgs.addView(Ui.label(this, "Todavía no hay mensajes con este negocio.", Ui.MUTED, 14));
        }
        for (int i = 0; list != null && i < list.length(); i++) {
            JSONObject m = list.optJSONObject(i);
            if (m != null) {
                msgs.addView(bubble(m));
            }
        }
        scroll.post(() -> scroll.fullScroll(View.FOCUS_DOWN));

        chips.removeAllViews();
        JSONArray rp = d.optJSONArray("replies");
        for (int i = 0; rp != null && i < rp.length(); i++) {
            JSONObject q = rp.optJSONObject(i);
            if (q == null) {
                continue;
            }
            TextView c = Ui.chip(this, q.optString("label"), false);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, -2);
            lp.rightMargin = Ui.dp(this, 6);
            String text = q.optString("text");
            c.setOnClickListener(v -> {
                input.setText(text);
                input.setSelection(input.getText().length());
            });
            chips.addView(c, lp);
        }
        if (d.optString("email").isEmpty()) {
            sendMail.setVisibility(View.GONE);
        }
        if (d.optString("wa").isEmpty()) {
            sendWa.setVisibility(View.GONE);
        }
    }

    private View bubble(JSONObject m) {
        boolean out = "out".equals(m.optString("dir"));
        LinearLayout wrap = new LinearLayout(this);
        wrap.setGravity(out ? Gravity.END : Gravity.START);
        wrap.setPadding(0, Ui.dp(this, 6), 0, Ui.dp(this, 6));
        LinearLayout b = new LinearLayout(this);
        b.setOrientation(LinearLayout.VERTICAL);
        b.setPadding(Ui.dp(this, 12), Ui.dp(this, 8), Ui.dp(this, 12), Ui.dp(this, 8));
        b.setBackground(Ui.round(this, out ? Color.parseColor("#2A2410") : Ui.CARD2, 14, out ? 0 : Ui.LINE));
        String who;
        if (!out) {
            who = "form".equals(m.optString("channel")) ? "Desde el diagnóstico" : "Te escribió";
        } else {
            who = m.optBoolean("auto") ? "Correo automático" : "Tú";
        }
        TextView top = Ui.label(this, who + " · " + m.optString("when"), out ? Ui.YELLOW : Ui.OK, 11);
        top.setPadding(0, 0, 0, 0);
        b.addView(top);
        String subj = m.optString("subject");
        if (!subj.isEmpty()) {
            TextView s = Ui.label(this, subj, Ui.MUTED, 12);
            s.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
            s.setPadding(0, Ui.dp(this, 2), 0, 0);
            b.addView(s);
        }
        TextView t = Ui.label(this, m.optString("body"), Ui.TEXT, 14);
        t.setTextIsSelectable(true);
        if (m.optBoolean("auto")) {
            t.setMaxLines(6);
            t.setEllipsize(android.text.TextUtils.TruncateAt.END);
            t.setOnClickListener(v -> {
                t.setMaxLines(Integer.MAX_VALUE);
                t.setEllipsize(null);
            });
        }
        b.addView(t);
        if (m.optBoolean("auto")) {
            int o = m.optInt("opens");
            TextView op = Ui.label(this, o > 0 ? "📬 Lo abrió " + o + (o == 1 ? " vez" : " veces") : "Sin abrir", o > 0 ? Ui.OK : Ui.MUTED, 11);
            op.setPadding(0, 0, 0, 0);
            b.addView(op);
        }
        int max = (int) (getResources().getDisplayMetrics().widthPixels * 0.85f);
        wrap.addView(b, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        b.post(() -> {
            if (b.getWidth() > max) {
                b.getLayoutParams().width = max;
                b.requestLayout();
            }
        });
        return wrap;
    }

    private void send() {
        String text = input.getText().toString().trim();
        if (text.isEmpty()) {
            Ui.toast(this, "Escribe tu respuesta o toca una respuesta rápida.");
            return;
        }
        if (sending) {
            return;
        }
        sending = true;
        sendMail.setText("Enviando…");
        load(Ui.json("id", id, "op", "send", "text", text));
    }

    private void viaWhatsApp() {
        if (data == null) {
            return;
        }
        String wa = data.optString("wa");
        String text = input.getText().toString().trim();
        if (!text.isEmpty()) {
            int q = wa.indexOf('?');
            try {
                wa = (q > 0 ? wa.substring(0, q) : wa) + "?text=" + URLEncoder.encode(text, "UTF-8").replace("+", "%20");
            } catch (Exception ignored) {
                // UTF-8 siempre existe.
            }
        }
        Ui.open(this, wa);
        Ui.api(this, "contact", Ui.json("op", "wa_log", "id", id, "why", "desde la conversación"), r -> { }, e -> { });
    }
}
