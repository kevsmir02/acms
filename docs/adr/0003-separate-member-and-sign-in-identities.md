# Use separate Member and Sign-in account identities

Q20 preserves a Member’s identity as access and external identifiers change. T3 uses separate database-generated PostgreSQL `bigint` keys for Members and Sign-in accounts because the core deployment creates its records under one write authority and needs no independent key generation across systems. Keep external identifiers as domain data and map historical records by source dataset, collection and record reference.

Enforce ownership and permissions on each protected action regardless of identifier predictability. Election deployment remains open under Q8.
