# Documentation decisions

## 2026-12-03

* **Decision**: Keep `docs/README.md` as the VuePress home instead of adding `docs/index.md`. VuePress maps `README.md` to `/`, and an `index.md` in the same directory would collide with that route.
* **Decision**: Document the current behavior instead of describing intended behavior that the code does not implement.
* **Decision**: Remove `base_url` from the config and docs. The package never reads it, and no shipped feature needs a public URL. Keep `timezone` and use it as the default monitor timezone and due-date fallback.
* **Decision**: Remove `public` from the model's fillable attributes and casts. The migration has no column for it and no feature requires one, so no schema change was added.
* **Decision**: Remove the "Known issues" section after fixing the listed defects. The behavior is documented where it belongs (usage, advanced usage, and API reference) instead of as a defect list.
* **Decision**: Register the `saving` hook under the correct `bootSupportsCronHealthCheck()` name. It computes a missing `next_due_date`, preserves an explicitly supplied date, and only recalculates on scheduling changes when no explicit due date is part of the same save.
