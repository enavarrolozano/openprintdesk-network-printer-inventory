# OpenPrintDesk 1.0.0 release checklist

This checklist is for preparing the first stable public release. The current plugin version is 0.4.3; 1.0.0 remains pending release approval.

## Project decisions

- [x] Choose and approve the project license: GPL-2.0-or-later.
- [ ] Confirm the GitHub organization or account and repository name.
- [ ] Confirm the public support and security contact to publish, if one will be listed.

## Release review

- [ ] Complete a visual review of the administration panel and the public shortcode at desktop and mobile widths.
- [ ] Review the bilingual instructions and screenshots for accidental internal network details or credentials.
- [x] Confirm that public password reveal is intentional for the deployment and clearly documented to site owners.
- [ ] Run PHP syntax and compatibility checks in an environment with the supported PHP versions.
- [ ] Verify on the supported WordPress versions, including a Multisite site.
- [ ] Confirm upgrade behavior from the current installed version and retention of printer records.
- [ ] Update the plugin header, `readme.txt`, README, and changelog together to 1.0.0.
- [ ] Build and inspect the release ZIP, then install it on a clean WordPress site.
- [ ] Create the 1.0.0 Git tag after the release candidate is approved.

## Current review notes

- The user has installed and confirmed the 0.4.0 package works. Version 0.4.3 includes public password reveal, visual/content refinements, and the OpenPrintDesk admin menu; it still needs to be installed and reviewed.
- A live visual inspection could not be completed in this session because the available browser window was minimized and could not be restored. The user can provide a fresh screenshot or open the page in a visible browser session for that review.
- The local development environment does not have PHP installed, so PHP linting must be completed elsewhere.
