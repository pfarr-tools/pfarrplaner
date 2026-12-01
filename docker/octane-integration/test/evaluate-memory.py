#!/usr/bin/env python3
"""Bewertet den Speichertrend eines Octane-Workers über wiederholte Requests.

Als Memory-Leak gilt hier ein anhaltender Anstieg des Worker-Speichers nach der
Aufwärmphase: Der Median des letzten Drittels der Messproben liegt zeitgleich
über dem Median des ersten Drittels, der lineare Trend ist positiv und das
Wachstum überschreitet den konfigurierten Schwellenwert. Kurzfristige Spitzen
und Sägezahn-Muster durch Garbage Collection werden durch die Medianfenster
bewusst nicht als Leak gewertet.
"""

from __future__ import annotations

import json
import re
import statistics
import sys
from pathlib import Path

UNIT_SCALE = {
    "B": 1,
    "kB": 1000,
    "MB": 1000 ** 2,
    "GB": 1000 ** 3,
    "KiB": 1024,
    "MiB": 1024 ** 2,
    "GiB": 1024 ** 3,
    "TiB": 1024 ** 4,
}
USAGE_PATTERN = re.compile(r"([0-9]+(?:\.[0-9]+)?)([A-Za-z]+)")


def parse_usage(value: str) -> int | None:
    """Parst die von docker stats gelieferte Speicherangabe in Byte.

    Args:
        value: Rohwert aus der Spalte MEM USAGE.

    Returns:
        Speicherverbrauch in Byte oder None bei einem unlesbaren Wert.
    """
    match = USAGE_PATTERN.fullmatch(value.strip())
    if match is None or match.group(2) not in UNIT_SCALE:
        return None
    return round(float(match.group(1)) * UNIT_SCALE[match.group(2)])


def linear_slope(values: list[int]) -> float:
    """Berechnet die Steigung der linearen Regression über die Stichproben.

    Args:
        values: Speicherwerte in Byte in zeitlicher Reihenfolge.

    Returns:
        Bytes pro Stichprobe; 0 bei konstanten Werten.
    """
    count = len(values)
    if count < 2:
        return 0.0
    positions = list(range(count))
    mean_position = statistics.fmean(positions)
    mean_value = statistics.fmean(values)
    denominator = sum((position - mean_position) ** 2 for position in positions)
    if denominator == 0:
        return 0.0
    numerator = sum(
        (position - mean_position) * (value - mean_value)
        for position, value in zip(positions, values)
    )
    return numerator / denominator


def main() -> int:
    """Liest die Messreihe, schreibt die Bewertung und liefert den Status.

    Returns:
        0 ohne Leak, 1 bei einem erkannten Leak oder ungültigen Messdaten.
    """
    if len(sys.argv) != 5:
        raise SystemExit("Aufruf: evaluate-memory.py CSV JSON SCHWELLENWERT_MB MIN_STICHPROBEN")

    source = Path(sys.argv[1]).resolve()
    destination = Path(sys.argv[2]).resolve()
    limit_mb = float(sys.argv[3])
    min_samples = int(sys.argv[4])
    if limit_mb <= 0 or min_samples < 2:
        raise SystemExit("Schwellenwert und Mindeststichproben müssen positiv sein.")

    samples: list[dict[str, object]] = []
    for line in source.read_text(encoding="utf-8").splitlines()[1:]:
        parts = line.split(",", 1)
        if len(parts) != 2:
            continue
        memory_bytes = parse_usage(parts[1])
        if memory_bytes is None:
            continue
        samples.append({"timestamp_utc": parts[0], "memory_bytes": memory_bytes})

    if len(samples) < min_samples:
        raise SystemExit(
            f"Zu wenige Speicherstichproben: {len(samples)} von mindestens {min_samples}."
        )

    warmup_count = max(1, int(len(samples) * 0.2))
    measured = samples[warmup_count:]
    if len(measured) < 4:
        raise SystemExit("Die Messphase nach der Aufwärmung enthält zu wenige Stichproben.")

    window = max(1, len(measured) // 3)
    early = [int(sample["memory_bytes"]) for sample in measured[:window]]
    late = [int(sample["memory_bytes"]) for sample in measured[-window:]]
    early_median = int(statistics.median(early))
    late_median = int(statistics.median(late))
    growth = late_median - early_median
    slope = linear_slope([int(sample["memory_bytes"]) for sample in measured])
    limit_bytes = round(limit_mb * 1024 * 1024)
    leak = growth > limit_bytes and slope > 0 and late_median > early_median

    summary = {
        "sample_count": len(samples),
        "warmup_samples": warmup_count,
        "measured_samples": len(measured),
        "peak_memory_bytes": max(int(sample["memory_bytes"]) for sample in samples),
        "early_median_bytes": early_median,
        "late_median_bytes": late_median,
        "growth_bytes": growth,
        "slope_bytes_per_sample": round(slope, 2),
        "threshold_bytes": limit_bytes,
        "leak_detected": leak,
        "definition": (
            "Leak bei anhaltendem Anstieg nach der Aufwärmphase: "
            "Median des letzten Drittels über dem des ersten Drittels, "
            "positiver Trend und Wachstum über dem Schwellenwert."
        ),
        "started_at": samples[0]["timestamp_utc"],
        "finished_at": samples[-1]["timestamp_utc"],
        "samples": samples,
    }
    destination.write_text(json.dumps(summary, indent=2) + "\n", encoding="utf-8")

    growth_mib = growth / (1024 * 1024)
    print(
        f"Speichertrend: {summary['sample_count']} Stichproben, "
        f"Spitze {summary['peak_memory_bytes']} Byte, "
        f"Wachstum {growth_mib:.2f} MiB, "
        f"Trend {slope:.2f} Byte/Stichprobe, Schwellenwert {limit_mb:.2f} MiB."
    )
    if leak:
        print(
            "Memory-Leak erkannt: Der Worker-Speicher steigt über wiederholte "
            f"Requests von {early_median} auf {late_median} Byte "
            f"(+{growth} Byte) und überschreitet damit {limit_bytes} Byte. "
            "Kurzfristige Spitzen oder GC-Sägezähne gelten nicht als Leak; "
            "bewertet wird der anhaltende Anstieg nach der Aufwärmphase.",
            file=sys.stderr,
        )
        return 1

    print("Kein Memory-Leak innerhalb des konfigurierten Schwellenwerts erkannt.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
