# 15. A Standard day has six exercises

Date: 2026-12-23

## Status

Proposed. Changes one consequence of ADR-0010 (a 60-minute day has about 15 sets).

## Context

A Standard day (45 or 60 minutes) is five exercises of three sets. With a warm-up, the sets, the rests and the walk between exercises that comes to about 40 minutes, so someone who asked for an hour has time left over. A sixth exercise brings the same estimate to about 50.

Every Blueprint already declares a sixth Slot. It is tier 3, so only an Extended day (90 or 120 minutes) gets it: chest fly on Push, straight-arm pulldown on Pull, arms on Upper, abs on Legs, core on Full Body, rear delts on Arms.

## Decision

The sixth Slot becomes tier 2. A Standard day is six exercises, 18 sets. The Standard set budget for composed days goes from 16 to 18 for the same reason.

The durations and what they map to stay as ADR-0010 has them: 45 and 60 minutes are Standard.

## Consequences

- **Upper Body days get arm work at Standard**, and Legs and Full Body days get core. The zeroes the weekly volume audit pointed at (no direct arm work in the balanced 3-day week and in the lower-focus 3- and 4-day weeks) are gone.
- **An Extended day differs from a Standard one only by its two extra sets** (20 against 18): the same six exercises. If 90 minutes should feel like more, it needs a seventh Slot of its own.
- **45 and 60 minutes stay the same day.** For someone who really has 45 minutes, six exercises are a little over.
- The catalog has to fill the sixth Slot. Where it can't, the day says so ("No suitable exercise was available for…"), so this waits until the new exercises are in.
- Nobody's current Program changes. A Program generated or refreshed after this has the sixth exercise.
