# Upgrading

Notes for administrators and developers. Changes for users are in the [changelog](CHANGELOG.md).

## 1.0.0

First release. Nothing to upgrade.

### For developers

- Classes in `classes/local` are internal and can change in any release.
- The names inside of the shared document (`prosemirror`, `elements`, `files`, `codetext:<id>`, `comments`) are stored in the
  database and stay the same. See the [developer guide](docs/DEVELOPER.md).
