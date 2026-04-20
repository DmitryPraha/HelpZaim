package com.helpzaim.refund.common.util;

import java.util.Locale;

public final class DomainNormalizer {

    private DomainNormalizer() {
    }

    public static String normalize(String raw) {
        if (raw == null || raw.isBlank()) {
            return null;
        }

        String value = raw.trim().toLowerCase(Locale.ROOT);
        int atIndex = value.indexOf('@');
        if (atIndex >= 0 && atIndex + 1 < value.length()) {
            value = value.substring(atIndex + 1);
        }

        value = value.replaceFirst("^[a-z][a-z0-9+\\-.]*://", "");
        value = value.replaceFirst("^www\\.", "");

        int slash = value.indexOf('/');
        if (slash >= 0) {
            value = value.substring(0, slash);
        }
        int question = value.indexOf('?');
        if (question >= 0) {
            value = value.substring(0, question);
        }
        int hash = value.indexOf('#');
        if (hash >= 0) {
            value = value.substring(0, hash);
        }

        int colon = value.indexOf(':');
        if (colon >= 0) {
            value = value.substring(0, colon);
        }

        value = value.replaceAll("^\\.+|\\.+$", "");
        if (value.isBlank() || !value.contains(".")) {
            return null;
        }

        return value;
    }
}
