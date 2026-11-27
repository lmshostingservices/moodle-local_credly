# Release checklist: local_credly

1. Bump `$plugin->version` and `$plugin->release` in `version.php`, and add an entry to `CHANGES.md`.
2. CI must be green on Moodle 4.5, 5.0 and 5.1 (PHPUnit, phpcs, phpdoc, validate).
3. Build the ZIP with the folder `credly/` at its root, excluding `.git`, `.github` and `BUILD.md`:
   `git archive --format=zip --prefix=credly/ -o local_credly-<release>.zip HEAD -- . ':!.github' ':!BUILD.md'`
4. Record the SHA-256 of the ZIP.
5. Release through the LMS Labs release console (human-initiated upload only). Never rebuild a ZIP under an existing release identity.
6. Never commit Credly tokens, organisation IDs or client data.
