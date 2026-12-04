#!/usr/bin/env python3
"""Vergleicht k6-Zusammenfassungen mit der Performance-Baseline.

Die Baseline ist ein Ratchet: Sie wird ausschließlich bewusst und mit einer
begründeten Änderung der Datei ``baseline.json`` aktualisiert. Dieses Skript
schreibt nichts und bricht bei einer Verschlechterung außerhalb der
dokumentierten Toleranz ab.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path

DURATION_METRIC = "http_req_duration"
FAILED_METRIC = "http_req_failed"
CHECKS_METRIC = "checks"
P95_KEY = "p(95)"


def load_json(path: Path, description: str) -> dict:
    """Liest eine JSON-Datei und meldet fehlende oder ungültige Dateien.

    Args:
        path: Pfad zur JSON-Datei.
        description: Bezeichnung für Fehlermeldungen.

    Returns:
        Der eingelesene JSON-Inhalt als Objekt.

    Raises:
        SystemExit: Bei fehlender oder ungültiger JSON-Datei.
    """
    if not path.is_file():
        raise SystemExit(f"{description} fehlt: {path}")
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as error:
        raise SystemExit(f"{description} ist keine gültige JSON-Datei: {error}") from error
    if not isinstance(data, dict):
        raise SystemExit(f"{description} muss ein JSON-Objekt enthalten.")
    return data


def load_baseline(path: Path) -> dict:
    """Validiert Schema und Begründung der Baseline.

    Args:
        path: Pfad zur Baseline-Datei.

    Returns:
        Die geprüfte Baseline.

    Raises:
        SystemExit: Bei unvollständiger oder unzulässiger Baseline.
    """
    baseline = load_json(path, "Performance-Baseline")
    if baseline.get("schema_version") != 1:
        raise SystemExit("Performance-Baseline hat eine unbekannte schema_version.")
    if not str(baseline.get("reason", "")).strip():
        raise SystemExit("Performance-Baseline benötigt eine begründete reason-Angabe.")
    if not re.fullmatch(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z", str(baseline.get("updated_at", ""))):
        raise SystemExit("Performance-Baseline benötigt ein updated_at im Format YYYY-MM-DDTHH:MM:SSZ.")
    tolerances = baseline.get("tolerances")
    if not isinstance(tolerances, dict):
        raise SystemExit("Performance-Baseline enthält keine Toleranzen.")
    for key in ("duration_relative", "duration_absolute_ms", "rate_absolute"):
        value = tolerances.get(key)
        if not isinstance(value, (int, float)) or value < 0 or isinstance(value, bool):
            raise SystemExit(f"Toleranz {key} muss eine nicht negative Zahl sein.")
    scenarios = baseline.get("scenarios")
    if not isinstance(scenarios, dict) or not scenarios:
        raise SystemExit("Performance-Baseline enthält keine Szenarien.")
    for name, values in scenarios.items():
        if not isinstance(values, dict):
            raise SystemExit(f"Szenario {name} enthält keine Messwerte.")
        for key in ("http_req_duration_p95_ms", "http_req_failed_rate", "checks_rate"):
            metric = values.get(key)
            if not isinstance(metric, (int, float)) or metric < 0 or isinstance(metric, bool):
                raise SystemExit(f"Szenario {name} hat keinen gültigen Wert für {key}.")
    return baseline


def metric_values(summary: dict, name: str) -> dict:
    """Extrahiert die Werte eines Metrikeintrags aus einer k6-Zusammenfassung.

    Args:
        summary: Geladene k6-Zusammenfassung.
        name: Name der gesuchten Metrik.

    Returns:
        Die Werte der Metrik.

    Raises:
        SystemExit: Wenn die Metrik fehlt.
    """
    metrics = summary.get("metrics")
    if not isinstance(metrics, dict) or name not in metrics:
        raise SystemExit(f"k6-Zusammenfassung enthält keine Metrik {name}.")
    entry = metrics[name]
    if not isinstance(entry, dict) or not isinstance(entry.get("values"), dict):
        raise SystemExit(f"Metrik {name} enthält keine Messwerte.")
    return entry["values"]


def read_number(values: dict, key: str, name: str) -> float:
    """Liest einen numerischen Messwert aus einem Metrik-Werteobjekt.

    Args:
        values: Werteobjekt einer k6-Metrik.
        key: Name des Messwerts.
        name: Bezeichnung für Fehlermeldungen.

    Returns:
        Der Messwert als Gleitkommazahl.

    Raises:
        SystemExit: Wenn der Messwert fehlt oder nicht numerisch ist.
    """
    value = values.get(key)
    if not isinstance(value, (int, float)) or isinstance(value, bool):
        raise SystemExit(f"Messwert {name}.{key} fehlt oder ist nicht numerisch.")
    return float(value)


def compare_scenario(name: str, summary: dict, expected: dict, tolerances: dict) -> list[str]:
    """Vergleicht die Messwerte eines Szenarios mit der Baseline.

    Args:
        name: Szenarioname für Ausgaben.
        summary: Geladene k6-Zusammenfassung.
        expected: Baseline-Messwerte des Szenarios.
        tolerances: Erlaubte Abweichungen aus der Baseline.

    Returns:
        Liste der festgestellten Verschlechterungen; leer bei Erfolg.
    """
    regressions: list[str] = []
    duration = read_number(metric_values(summary, DURATION_METRIC), P95_KEY, DURATION_METRIC)
    limit = float(expected["http_req_duration_p95_ms"]) * (1 + float(tolerances["duration_relative"]))
    limit += float(tolerances["duration_absolute_ms"])
    print(f"{name}: p(95) {duration:.2f} ms (Baseline {expected['http_req_duration_p95_ms']} ms, Grenze {limit:.2f} ms)")
    if duration > limit:
        regressions.append(f"{name}: p(95) {duration:.2f} ms überschreitet {limit:.2f} ms")

    failed = read_number(metric_values(summary, FAILED_METRIC), "rate", FAILED_METRIC)
    failed_limit = float(expected["http_req_failed_rate"]) + float(tolerances["rate_absolute"])
    print(f"{name}: Fehlerquote {failed:.4f} (Grenze {failed_limit:.4f})")
    if failed > failed_limit:
        regressions.append(f"{name}: Fehlerquote {failed:.4f} überschreitet {failed_limit:.4f}")

    checks = read_number(metric_values(summary, CHECKS_METRIC), "rate", CHECKS_METRIC)
    checks_limit = float(expected["checks_rate"]) - float(tolerances["rate_absolute"])
    print(f"{name}: Prüfquote {checks:.4f} (Grenze {checks_limit:.4f})")
    if checks < checks_limit:
        regressions.append(f"{name}: Prüfquote {checks:.4f} unterschreitet {checks_limit:.4f}")

    return regressions


def parse_args() -> argparse.Namespace:
    """Parst die Kommandozeilenargumente des Baseline-Vergleichs.

    Returns:
        Die eingelesenen Argumente.
    """
    parser = argparse.ArgumentParser(description="Vergleicht k6-Metriken mit der Performance-Baseline.")
    parser.add_argument("--baseline", required=True, type=Path, help="Pfad zur Baseline-Datei")
    parser.add_argument(
        "--summary",
        required=True,
        action="append",
        metavar="NAME:PFAD",
        help="Szenarioname und Pfad einer k6-Zusammenfassung",
    )
    return parser.parse_args()


def main() -> int:
    """Führt den Baseline-Vergleich aus.

    Returns:
        Null bei Erfolg, eins bei einer festgestellten Regression.
    """
    args = parse_args()
    baseline = load_baseline(args.baseline)
    regressions: list[str] = []
    for raw in args.summary:
        if ":" not in raw:
            raise SystemExit(f"--summary erwartet NAME:PFAD, erhalten: {raw}")
        name, raw_path = raw.split(":", 1)
        if name not in baseline["scenarios"]:
            raise SystemExit(f"Szenario {name} ist in der Baseline nicht dokumentiert.")
        summary = load_json(Path(raw_path), f"k6-Zusammenfassung für {name}")
        regressions.extend(compare_scenario(name, summary, baseline["scenarios"][name], baseline["tolerances"]))

    if regressions:
        for regression in regressions:
            print(f"Performance-Regression: {regression}", file=sys.stderr)
        print("Baseline nur nach Begründung und Review aktualisieren.", file=sys.stderr)
        return 1
    print("Performance-Baseline eingehalten.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
