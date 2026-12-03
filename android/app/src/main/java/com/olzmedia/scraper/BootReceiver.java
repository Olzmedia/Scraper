package com.olzmedia.scraper;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/** Al encender el teléfono, vuelve a arrancar si estaba activado. */
public class BootReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context context, Intent intent) {
        String a = intent == null ? "" : String.valueOf(intent.getAction());
        if ((Intent.ACTION_BOOT_COMPLETED.equals(a) || Intent.ACTION_MY_PACKAGE_REPLACED.equals(a)) && Prefs.enabled(context)) {
            try {
                ScraperService.start(context);
            } catch (Exception ignored) {
                // Android puede negar el arranque en segundo plano; se activa al abrir la app.
            }
        }
    }
}
