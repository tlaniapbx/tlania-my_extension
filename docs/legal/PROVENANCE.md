# Provenance: tlania-my_extension

Not legal advice. Facts are taken from the local clone; unknown values are NOASSERTION.

| Item | Value | Evidence |
|---|---|---|
| Upstream project | IssabelFoundation/my_extension (https://github.com/IssabelFoundation/my_extension) | tlania-distro `docs/legal/PROVENANCE.md` section 2. The clone has no upstream remote, so the link is not verifiable offline; NOASSERTION beyond that record |
| Local remote | https://github.com/tlaniapbx/tlania-my_extension.git | `git remote -v` |
| Upstream branch | NOASSERTION | not derivable offline |
| Fork-point commit | NOASSERTION | not derivable offline; history was rewritten once (filter-repo), so dates are indicative |
| First local commit | 2017-05-31 (80 commits in this clone) | `git log --reverse` |
| Original license | By file header text: Elastix/Issabel notice "subject to the General Public License (GPL) Version 2" (11 files, read as GPL-2.0-only per S19); the remaining files carry no statement | file headers; `REUSE.toml` |
| Repository `LICENSE` file | GPL version 2 (June 1991), kept unchanged | `LICENSE` |

Tlania changes: Debian 13 packaging (`debian/`), CI (`.github/`), regression tests (`tests/`), the
mechanical Issabel-to-Tlania rename, Spanish translations of the module pages and bug fixes, made by
Evert Daniel Romero Garrido <tlaniapbx@gmail.com>; the modified files carry a `Modifications Copyright (C) 2026`
block. Original notices are preserved.
