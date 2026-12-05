# KonfiApp-QR-Code Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** KonfiApp-QR-Codes mit node-qrcode erzeugen, als SVG ausgeben und die überflüssige qrencode-Abhängigkeit entfernen.

**Architecture:** Der bestehende `QRService` bleibt der zentrale Generator und ruft ein Node-Skript auf, das das bereits installierte npm-Paket `qrcode` nutzt. SVG ist die Standardausgabe, PNG bleibt als Variante für Word-Dokumente erhalten.

**Tech Stack:** PHP 8.4, Node.js 22, npm-Paket qrcode 1.5.4, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-11-03-konfiapp-qr-code-design.md`

## Global Constraints

- Der Payload wird vor der Kodierung um abschließende Zeilenumbrüche bereinigt und als Datei übergeben.
- SVG mit 380x380, Ruhezone 1, Fehlerkorrektur M; `format=png` erzeugt die Rastervariante für DOCX.
- `.env`, Laufzeitdaten und unbeteiligte Arbeitsstände bleiben unverändert.
- Vor dem Push laufen fokussierter Test, relevante Docker-Prüfung und `git diff --check`.

## Review Focus

- Kompatibilität: Pfaddefinitionen des Beispielcodes stimmen mit der KonfiApp-Darstellung überein.
- Shell-Sicherheit: Dateipfade bleiben escaped; der Payload wird nicht als Argument übergeben.
- SVG-Kompatibilität: PhpWord erhält weiterhin PNG; Browser-Ausgaben erhalten SVG.
- Abhängigkeiten: `qrencode` wird aus dem Image und der Dokumentation entfernt.

### Task 1: QR-Befehl testbar und kompatibel machen

**Files:**
- Modify: `src/app/Services/QRService.php`
- Add: `src/scripts/generate-qr.mjs`
- Test: `src/tests/Unit/Services/QRServiceUnitTest.php`
- Fixture: `src/tests/Fixtures/konfiapp-qr-example.svg`

- [x] Failing test schreiben, der die Befehlszeile und die Übereinstimmung mit der KonfiApp-Fixture prüft.
- [x] Node-Skript mit SVG- und PNG-Ausgabe ergänzen.
- [x] `QRService` auf den Skriptaufruf umstellen.
- [x] Fokussierten Test erneut ausführen und Erfolg prüfen.

### Task 2: Laufzeitabhängigkeit und Dokumentation bereinigen

**Files:**
- Modify: `Dockerfile`
- Modify: `docs/manual/administratorhandbuch/installation-docker.md`

- [ ] `qrencode` aus der Debian-Paketliste entfernen.
- [ ] Dokumentation auf node-qrcode und SVG-Ausgabe umstellen.
- [ ] Docker-Konfiguration statisch prüfen.

### Task 3: Abschlussprüfung und Veröffentlichung

- [ ] `git diff --check` und fokussierte PHP-/JS-Tests ausführen.
- [ ] Änderungen mit einem Commit unter Bezug auf Issue #368 versehen und nach `origin/main` pushen.
