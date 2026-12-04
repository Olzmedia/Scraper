package com.olzmedia.scraper;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.text.InputType;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.Spinner;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.NumberFormat;
import java.util.Locale;

/** Crear una propuesta (paquete, precio y nota) y enviarla por WhatsApp o por correo. */
final class Proposals {
    private Proposals() {}

    static String money(double v) {
        return NumberFormat.getIntegerInstance(new Locale("es", "CO")).format(Math.round(v));
    }

    static AlertDialog.Builder dialog(Context c) {
        return new AlertDialog.Builder(c, android.R.style.Theme_DeviceDefault_Dialog_Alert);
    }

    static void create(Activity a, int id, String name, JSONArray packages, Runnable done) {
        if (packages == null || packages.length() == 0) {
            Ui.toast(a, "Configura tus paquetes en WordPress → Ajustes → Contacto.");
            return;
        }
        LinearLayout f = new LinearLayout(a);
        f.setOrientation(LinearLayout.VERTICAL);
        f.setPadding(Ui.dp(a, 20), Ui.dp(a, 8), Ui.dp(a, 20), 0);
        f.addView(Ui.label(a, "Paquete", Ui.MUTED, 13));
        Spinner sp = new Spinner(a);
        String[] names = new String[packages.length()];
        for (int i = 0; i < packages.length(); i++) {
            JSONObject pk = packages.optJSONObject(i);
            double pr = pk == null ? 0 : pk.optDouble("price", 0);
            names[i] = (pk == null ? "" : pk.optString("name")) + (pr > 0 ? " · $" + money(pr) : "");
        }
        ArrayAdapter<String> ad = new ArrayAdapter<>(a, android.R.layout.simple_spinner_item, names);
        ad.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        sp.setAdapter(ad);
        f.addView(sp);
        f.addView(Ui.label(a, "Precio", Ui.MUTED, 13));
        EditText price = new EditText(a);
        price.setInputType(InputType.TYPE_CLASS_NUMBER);
        price.setSingleLine(true);
        f.addView(price);
        f.addView(Ui.label(a, "Nota para el cliente (opcional)", Ui.MUTED, 13));
        EditText note = new EditText(a);
        note.setHint("Ej.: incluye el dominio por un año");
        note.setMinLines(2);
        f.addView(note);
        sp.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int pos, long rowId) {
                JSONObject pk = packages.optJSONObject(pos);
                double pr = pk == null ? 0 : pk.optDouble("price", 0);
                price.setText(pr > 0 ? money(pr) : "");
            }

            @Override
            public void onNothingSelected(AdapterView<?> parent) {
            }
        });
        dialog(a).setTitle("Propuesta para " + name)
                .setView(f)
                .setPositiveButton("Crear", (x, y) -> Ui.api(a, "contact",
                        Ui.json("op", "proposal", "id", id, "package", sp.getSelectedItemPosition(), "price", price.getText().toString(), "note", note.getText().toString()),
                        r -> ready(a, id, name, r, done),
                        e -> Ui.toast(a, "No se pudo crear: " + e)))
                .setNegativeButton("Cancelar", null)
                .show();
    }

    static void ready(Activity a, int id, String name, JSONObject r, Runnable done) {
        String url = r.optString("url");
        String wa = r.optString("wa");
        String email = r.optString("email");
        AlertDialog.Builder d = dialog(a).setTitle("✓ Propuesta lista")
                .setMessage("Envíasela a " + name + ". Te avisamos cuando la abra y si la acepta.\n\n" + url);
        if (!wa.isEmpty()) {
            d.setPositiveButton("WhatsApp", (x, y) -> {
                Ui.open(a, wa);
                Ui.api(a, "contact", Ui.json("op", "wa_log", "id", id, "why", "propuesta"), rr -> { }, e -> { });
                if (done != null) {
                    done.run();
                }
            });
        }
        if (!email.isEmpty()) {
            d.setNeutralButton("Correo", (x, y) -> Ui.api(a, "contact", Ui.json("op", "proposal_mail", "id", id), rr -> {
                Ui.toast(a, "Propuesta enviada por correo.");
                if (done != null) {
                    done.run();
                }
            }, e -> Ui.toast(a, "No se pudo enviar: " + e)));
        }
        d.setNegativeButton("Copiar enlace", (x, y) -> {
            ClipboardManager cm = (ClipboardManager) a.getSystemService(Context.CLIPBOARD_SERVICE);
            if (cm != null) {
                cm.setPrimaryClip(ClipData.newPlainText("Propuesta", url));
                Ui.toast(a, "Enlace copiado.");
            }
            if (done != null) {
                done.run();
            }
        });
        d.show();
    }
}
