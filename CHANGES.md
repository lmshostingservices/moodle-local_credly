# Changes

## 1.0.3 (2026113001)
- Explicit require_login() on the report and badge templates pages, and an explicit site configuration capability check on the templates page (both were already protected by the admin page setup).
- Test handler is called directly instead of through call_user_func().

## 1.0.2 (2026113000)
- Release packaging: add LICENSE, thirdpartylibs.xml and this changelog to the plugin ZIP for the LMS Labs release reviewer. No code changes.

## 1.0.1 (2026112701)
- Moodle 5.0 and 5.1 support (PHPUnit 11 attributes). Tested on Moodle 4.5 LTS, 5.0 and 5.1.

## 1.0.0
- First release: per-course activity-to-badge mappings, background issuing with retries and duplicate protection, issuance report with retry and CSV/Excel download, privacy provider.
