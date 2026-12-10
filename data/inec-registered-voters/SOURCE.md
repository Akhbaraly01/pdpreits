# Registered voters per polling unit — source note

File: `voter_info.csv` (12,696,974 bytes)

Aggregate registered-voter counts per polling unit from the public
`anndawn/Nigeria-2023-election` dataset (CCIJ 2023 election analysis). That
dataset states the registered-voter file was originally published by INEC in
early 2023. No voter names, photographs, addresses or identifiers are included;
only the polling-unit code and the aggregate registered-voter count.

Reconciliation performed 2026-12-10:

- Bauchi (state code 05): 5,423 polling units; file total 2,749,268 — exactly
  the INEC published Bauchi registered-voter total for the 2023 register.
- Nationally the file sums to the INEC published 2023 state totals for 35 of
  37 states/FCT exactly. Akwa Ibom is short by 112,778 and Kogi by 56,583
  against the INEC published state totals; those two states are flagged by
  `php artisan inec:sync-registered-voters` rather than silently adjusted.

Used by `php artisan inec:sync-registered-voters` to correct
`polling_units.registered_voters`, the box-01 `polling_unit_boxes` values and
the derived `wards.registered_voters` sums.
