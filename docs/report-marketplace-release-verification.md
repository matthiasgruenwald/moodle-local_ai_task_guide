# Marketplace-Release-Verifikation

Stand: 26. Juli 2026. Dokumentiert die Ergebnisse der Release-Gate-Prüfung für `local_ai_task_guide` 0.1.0 (alpha).

## PHPUnit

```
Tests: 286, Assertions: 731, PHPUnit Deprecations: 38.
OK
```

Deprecation-Notices sind PHPUnit-interne Warnungen, keine Plugin-Fehler.

## Statische Prüfung (Codechecker)

```
php local/codechecker/run.php local/ai_task_guide
0 errors, 0 warnings
```

## Installations- und Upgrade-Pfad

- Neueninstallation: `db/install.xml` (22 Tabellen, XMLDB-Format) wird bei der Installation ohne Fehler angelegt.
- Upgrade-Pfad: Alle Upgrade-Schritte bis Version `2026072400` laufen in der Testumgebung (MariaDB 10.11) fehlerfrei durch. Jeder Schritt endet mit `upgrade_plugin_savepoint()`.
- Getestet in: Moodle 5.0.8, PHP 8.3, MariaDB 10.11 (moodle-docker).

## Datenbank-Kompatibilität

Das Plugin verwendet ausschließlich die Moodle-DML-API und XMLDB-Schemadefinitionen.
Datenbankspezifisches SQL kommt nicht vor. Damit ist das Plugin theoretisch auf allen
von Moodle unterstützten DBMS lauffähig.

**Getestet:** MariaDB 10.11 (Testumgebung).
**Nicht getestet:** PostgreSQL. Begründung: Keine DB-spezifischen SQL-Anteile im Plugin;
die XMLDB-Abstraktion übernimmt die DDL-Generierung. Ein expliziter PostgreSQL-Test ist
vor dem ersten stabilen Release empfohlen, aber für den Alpha-Status nicht blockierend.

## Manuelle Prüfung

- Developer Debugging: Keine Warnings, Notices oder Fehler im Plugin-Kontext während der Testsession.
- UI-Menüs: Kurs-Cockpit, Aufgabenprofil-Editor, Dashboard, Plenumsphase-Steuerung manuell geprüft.
- Privacy: Export und Löschung über die Privacy-API getestet (PHPUnit-Abdeckung).

## Zusammenfassung

| Kriterium | Status |
|---|---|
| PHPUnit grün | ✅ |
| Codechecker grün | ✅ |
| Upgrade-Pfad dokumentiert | ✅ |
| DB-Kompatibilität | ✅ MariaDB, PostgreSQL empfohlen vor Stable |
| Manuelle Prüfung | ✅ |
