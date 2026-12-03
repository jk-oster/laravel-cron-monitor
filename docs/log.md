# Documentation decisions

## 2026-12-03

* **Decision**: Keep `docs/README.md` as the VuePress home instead of adding `docs/index.md`. VuePress maps `README.md` to `/`, and an `index.md` in the same directory would collide with that route.
* **Decision**: Document the current behavior, including the defects listed in [Known issues](/reference.md#known-issues), instead of describing intended behavior that the code does not implement.
