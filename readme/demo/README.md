# README screenshots

Regenerates the README screenshots from a demo app with fake logs of a fictional shop.

```bash
readme/demo/run.sh                 # all screenshots
readme/demo/run.sh dashboard,logs  # only some: dashboard, logs, logs-dark-mode, bookmarks, global-search, live, features
```

Needs Docker and Python 3. The script builds the assets, generates about 30k log lines for the last 14 days
(`genlogs.py`), starts the demo kernel (`app/`) in the `php` image, takes screenshots with Playwright
(`shoot.cjs`) on a 2560px wide screen into `readme/origin/` and saves a copy downscaled to 1000px into `readme/`. During the Live screenshot `live_append.py` appends new entries.
Containers are removed at the end; generated logs, `vendor` and `node_modules` stay here and are git-ignored.
