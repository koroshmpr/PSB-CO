# Estimator guard («امنیت برنامه برآورد»)

The website is the access server for the company's local estimating app (`psb-estimator`). It decides which computers may run the app, shows who is online and what they work on, and sends admins a daily report. Code: `theme/inc/estimator-guard/`. It needs the RFQ module (the bot channels and the estimator API key).

## Turning it on and off
| Mode | What happens |
|---|---|
| `off` | Nothing is checked or recorded. Every app call gets `{mode:"off"}`, and the app runs as before. |
| `observe` (default) | Devices, approvals, the online list, reports and the bot all work, but the app never locks. |
| `enforce` | The app does not open on a device that is unapproved, rejected or cut off. |

The mode can be switched in three places:
- the dashboard: «استعلام‌ها ← امنیت برنامه برآورد ← روشن و خاموش»;
- the bot: «وضعیت», then a confirmation. A linked admin can also turn the system back on this way while it is off;
- **the emergency switch**: `define( 'PSB_EST_GUARD_DISABLE', true );` in `wp-config.php`. It wins over everything and works even when the dashboard won't open.

Nothing has to be deleted to stop the system.

## Files
| File | Purpose |
|---|---|
| `estimator-guard.php` | Loader. It is skipped when the RFQ estimator API is missing. |
| `store.php` | Settings, mode, users, devices, daily activity, event log. All of it lives in options with autoload off. |
| `license.php` | Ed25519 keypair (libsodium) and signed licenses `b64url(json).b64url(sig)`. |
| `bot.php` | Bale and Telegram: an own bot per channel (option `psb_eg_bots`, recommended) or the RFQ bot when empty (the Telegram relay always comes from `psb_rfq_channels`): approve/reject buttons, commands, chat linking, webhook or getUpdates polling. |
| `rest.php` | The app's endpoints and the bot webhook. |
| `report.php` | Daily report (hourly cron; sent once a day at or after `report_hour`). The day is marked done only after a successful send; otherwise it is retried, at most 6 times (`psb_eg_report_try`). Text: totals, then each user, computer, time and projects; refused connections are named by computer with what they mean. |
| `actions.php` | `psb_eg_do()`: the management actions shared by the dashboard and the mobile panel. |
| `admin.php` | Dashboard page (admin-ui kit) in tabs (`?tab=`): نمای کلی, دستگاه‌ها, کاربران و بات, گزارش کار, رویدادها, تنظیمات. Each settings card is saved on its own (`settings` + `part` general / report / bots). |
| `panel.php` | Mobile panel `/panel/estimator/` (admins only): `GET`/`POST psb-panel/v1/guard`. It offers the same actions except settings, bot tokens and keys. The screen is `guardScreen()` in `theme/pwa/src/panel.js`, with tabs کلی / دستگاه‌ها / کاربران / گزارش. |

**Options:**
- `psb_eg_settings`, `psb_eg_users`, `psb_eg_devices`, `psb_eg_activity` (90 days), `psb_eg_log` (500 entries);
- `psb_eg_bots` (own bot tokens), `psb_eg_keys` (holds the private key, so it never leaves the site), `psb_eg_offsets`, `psb_eg_seen_chats`, `psb_eg_report_day`, `psb_eg_report_try`.

**Changing them:** always through `psb_eg_change( $name, $callback )`. It takes a DB lock, reads the option fresh, writes it and releases the lock. Never send HTTP inside the callback.

## App API
Every route is under `psb/v1/estimator/guard/` and needs the same key as `psb/v1/estimator/*` (`X-PSB-Key`).

| Route | Body | Notes |
|---|---|---|
| `POST hello` | `device`, `secret`, `user`, `name`, `version`, `platform` | Registers a new device as `pending` and notifies the admins. |
| `POST beat` | `device`, `secret`, `version`, `project`, `counts{est,quote,draw}` | Counts minutes only for active devices, at most 2× the beat interval per beat. |
| `POST redeem` | `device`, `secret`, `code` | A 6-digit code from the bot (10 minutes, single use; Persian digits are accepted). |

**Request rules:**
- `device` is 24–64 hex characters, from the machine fingerprint.
- `secret` is 32–128 characters, made by the app on its first run.
- The site stores only an HMAC of the secret. A known id sent with the wrong secret gets 403 and a «forged» log entry.

**Answer:** `{mode, status, user, name, license, pk, offline_days, beat_sec, message}`.
- `license` is sent only for active devices. Its `exp` is now + `offline_days`.
- The app verifies the license with `pk`.
- «کلید امضای تازه» in the dashboard replaces the keypair. After that, every app needs to reach the site once to get a new license.

**Limits:**
- each user may have at most `max_devices` active devices (default 3);
- at most 200 devices in total;
- in 10 minutes, 60 calls per device and 1200 per IP (a whole office shares one IP).

A `redeem` code is used up only when the approval succeeds.

## Bot
**Users:** the dashboard creates them, with the role `admin` or `user`.

**Linking a chat:** «کد اتصال» makes an 8-character code that lasts 2 days. The user sends it to the bot, as plain text or `/start CODE`. Only private chats are answered; the RFQ sales groups and channels are ignored.

**Admins:** every admin gets every request; the first answer wins. The other admins' messages are then edited to show «تأیید شد توسط …». The commands are:
- «دستگاه‌ها»: list the devices, with rename, cut-off and reconnect buttons; a rejected device has «بررسی دوباره» (also in the dashboard and the panel);
- «گزارش امروز»: today's report;
- «کد ورود»: make a sign-in code for a user;
- «وضعیت»: switch the mode.

**Users:** «دستگاه‌های من» lists their own devices. Sign-in codes and approval messages also reach them in the bot.

**Receiving bot messages:**
- **Webhook:** `psb/v1/eg-bot/<bale|telegram>/<hmac secret>`. It is turned on by a button under «تنظیمات».
- **Polling fallback:** `getUpdates` runs every 2 minutes by cron. It also runs when a pending app calls in or when the dashboard opens.
- **RFQ helper:** the RFQ «find Chat ID» helper also lists the chats the guard has seen, so it keeps working while a webhook is set.

## Data rules
- Only these are stored: project names, counts, minutes, app version, OS name and last IP.
- No drawings, BOMs, prices or customer data are sent.
- Bot tokens stay in `psb_eg_bots` (own bot, masked in the dashboard, like `psb_bc_bots`) or `psb_rfq_channels`; never in git or docs.
