# Helixona Website

WordPress child theme for helixona.com (parent theme: Hello Elementor).

## Structure

- `wp-content/themes/hello-theme-child-master/`: the child theme (upload as a zip under Appearance → Themes)
  - `page-templates/become-a-patient.php`: Become a Patient / Book a Treatment intake (Dev Spec v1)
  - `assets/js/become-a-patient.js`: step logic (Screen 00, A1–A8, H1–H5, B1–B4, H9–H10)
  - `assets/js/become-a-patient-catalog.js`: service catalog (sample data until the clinic catalog is connected)
  - `assets/js/become-a-patient-api.js`: submission (contact → WordPress, health answers → AWS only)
  - `inc/become-a-patient.php`: page setup, AJAX handler and e-mails
  - `inc/soli-widget.php`, `assets/js/soli-widget.js`, `assets/css/soli-widget.css`: Soli on the website (the golden sphere, bottom right; on by default on the development site only, Settings → Reading)
  - `inc/performance.php`: page speed. Works on the finished HTML of every public page: one style sheet per page (kept in `wp-content/uploads/hx-perf/`), scripts that run after the page is drawn, Analytics loaded at the first interaction, WebP copies of media library images made in the background, the first-screen background preloaded. Add `?hx_perf=0` to any address to see the page without it; `define( 'HX_PERF', false );` in `wp-config.php` turns it off for a site
  - `assets/fonts/`, `assets/css/hx-fonts.css`: Manrope and Playfair Display, served from the theme
- `infra/soli-web/`: Soli's service for the website (AWS Lambda `helixona-soli-web`): `deploy.sh` for AWS CloudShell, `node test.mjs` to check it, `node local.mjs` to try the widget without AWS, `node build-knowledge.mjs` to refresh the shipped copy of the site's text
- `local-wp/`: Docker setup to run WordPress locally with the theme mounted

## Run locally

```bash
cd local-wp && docker compose up -d
```

Then open http://localhost:8080.

## Deploy

Each branch publishes itself. The web server reads this repo every minute and copies the theme to the site of the branch that changed:

| Branch | Site |
|---|---|
| `development` | https://helixona.com/development/ |
| `staging` | https://helixona.com/staging/ |
| `main` | https://helixona.com/ (live) |

- One-time setup on the server, as the site's cPanel user: `curl -fsSL https://raw.githubusercontent.com/crpozo/helixona-web/main/deploy/install.sh | bash`
- Log: `~/helixona-deploy/deploy.log`. A commit with a PHP syntax error is refused and the site stays as it was.
- Undo a deploy: revert the commit, or restore the previous theme from `~/helixona-deploy/backups/` (the last 10 per site are kept).
- Only the theme folder is deployed. Content edited inside WordPress lives in each site's database.

## Entry points

- `/become-a-patient/`: Become a Patient (Screen 00)
- `/become-a-patient/#book-a-treatment`: Book a Treatment (straight to Individual Therapies)
- `/become-a-patient/#chronic`, `#health-optimization`: deep links into each branch

The form runs in display-only mode by default (`HX_PATIENT_MOCKUP`): nothing is sent, charged or uploaded.
Turn real sending on with `define( 'HX_PATIENT_MOCKUP', false );` in `wp-config.php`.
