# Tests

## Plugin unit tests (no WordPress required)

Runs the pure PHP scoring engine, performance parser, place assigner, CSV helpers, and name formatter checks:

```bash
php app/plugin/olympos/tests/unit/run.php
```

## Plugin integration tests (throwaway WordPress site only)

> **Warning:** `integration-test.php` ends by erasing plugin data. Never run it against a production site or a LocalWP site containing data you want to keep.

```bash
SSM_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file wp-content/plugins/olympos/tests/integration-test.php
```

Additional plugin test scripts:

- `app/plugin/olympos/tests/entry-test.php`
- `app/plugin/olympos/tests/staff-test.php`

## Site-level / theme tests

Future end-to-end tests (e.g., Playwright smoke tests for landing page rendering, shortcode fallbacks, mobile nav, and logged-out live refresh) belong in this directory.
