# Careers: «همکاری با ما»

The careers page lives at `/careers/`. It is the archive of the CPT `psb_job`. The page lists job ads, takes applications (with an optional résumé) and sends each one to HR by e-mail, Bale and Telegram. Everything is managed in the dashboard menu «همکاری با ما».

## Files

| File | Role |
|---|---|
| `theme/inc/careers/careers.php` | Entry point: constants and requires. Loaded after `inc/rfq/rfq.php`, which it needs |
| `inc/careers/options.php` | Lists (types, education, experience, military, start), settings `psb_jobs_settings`, seed positions, Jalali helpers |
| `inc/careers/cpt.php` | CPT `psb_job`, taxonomy `psb_job_position`, private CPT `psb_job_app`, caps, seed, codes `JOB-1405-0001`, data accessors, résumé download/delete |
| `inc/careers/rest.php` | `POST /psb/v1/careers/apply` (multipart, file field `resume`) |
| `inc/careers/notify.php` | E-mail, Bale and Telegram. Sent after the response is flushed, logged per channel |
| `inc/careers/admin.php` | Ad details box, list columns, application view (status, notes, résumé, resend), menu badge, «تنظیمات» page |
| `inc/careers/frontend.php` | `psb_careers_url()`, assets, `[psb_careers_form]`, JobPosting JSON-LD, hides the sales CTA band |
| `theme/archive-psb_job.php` | The careers page: hero, filterable cards, «چرا پارس سوئیچ بورد», hiring steps, general form `#apply` |
| `theme/single-psb_job.php` | One ad: details, tasks, requirements, benefits, form with the position fixed, summary panel, other ads |
| `theme/template-parts/careers/{job-card,apply-form}.php` | Card and form markup |
| `theme/css/careers.css`, `theme/js/careers.js` (+ `.min.js`) | Plain CSS and vanilla JS, loaded only on careers pages |

After editing `careers.js`:

```bash
cd themes/PSB-CO && node_modules/.bin/esbuild theme/js/careers.js --minify --target=es2017 --legal-comments=inline --outfile=theme/js/careers.min.js
```

## Data

- **Positions:** taxonomy `psb_job_position` (hierarchical, not public). Departments are parents and positions are children.
  - The form groups them by department (optgroups). A last option «سایر» takes free text.
  - The seed list (`psb_jobs_seed_positions()`) is inserted once (option `psb_jobs_seeded`). After that it is edited in «موقعیت‌های شغلی».
- **Ads:** CPT `psb_job`. The ad uses its title, the editor (free text), the excerpt (card summary) and one position term.
  - Meta `_psb_job_*`: `type`, `city`, `location`, `exp` (min years), `edu`, `major`, `salary`, `capacity`, `deadline` (typed in Jalali, stored as Gregorian `Y-m-d`), `urgent`, `closed`, and `tasks`/`reqs`/`benefits` (one item per line).
  - An ad is closed if `closed` is ticked, its deadline has passed, or it is not published. Closed ads are hidden unless «آگهی‌های بسته» is on.
- **Applications:** private CPT `psb_job_app`, with capability `edit_psb_job_apps` (administrator, editor).
  - Meta `_psb_job_app_*`: `code`, `status` (new/review/interview/pool/hired/rejected), `data`, `files`, `job`, `term`, `log`, `notes`, `ip`, `ua`.
  - The admin search finds code, mobile, name, position and city.
- **Résumé:** PDF/DOC/DOCX/JPG/PNG, checked by magic bytes, up to `max_mb` (default 5).
  - Stored with the RFQ private storage, in `uploads/psb-rfq/<bucket>/`: deny-all, claimed, and deleted with the application.
  - Staff download it through `admin-post.php?action=psb_job_file`, which needs a nonce and the capability.

## Security and caching

The page HTML has no nonce, so it is cache-safe. The JS fetches the RFQ session token (`GET /psb/v1/rfq/session`) at runtime. The server then checks:

- HMAC token, time-trap, 12-hour max age, single use
- the math challenge, if it is on in RFQ settings
- honeypot `website`
- rate limit: 4 per hour per IP
- full server-side validation that mirrors the JS; a portfolio link is checked by its form only (no DNS lookup)

## Notifications

They use the **RFQ bot tokens** (`psb_rfq_channels`); no secrets are stored here. Each channel has its own switch in «همکاری با ما ← تنظیمات».

- **E-mail recipients:** if empty, the RFQ e-mail recipients get the message, then the admin e-mail.
- **HR Bale / Telegram Chat IDs:** if empty, the RFQ chats get the message.
- **Résumé:** it is attached to the e-mail and sent as a document to the bots (switch «فایل رزومه»).

## Menus (editable in «نمایش ← فهرست‌ها»)

- **Header:** «همکاری با ما» is a normal item of the Primary menu, under «درباره شرکت». Its icon and the «n فرصت شغلی فعال» description are added by `inc/nav.php`.
- **Footer:** the columns come from the locations `footer-col-1` (title = menu name, e.g. «محصولات») and `footer-col-2` («اعتبارنامه‌ها»). A leading «فوتر — » is dropped from the title. With no menu assigned, the old automatic lists are shown.
- On live, `psb_live_menus_setup()` (in `inc/live-setup.php`, run once through `psb_live_content_1`) creates these menus from today's links. It also adds the Bale channel social link and the IP64 type-test report.
