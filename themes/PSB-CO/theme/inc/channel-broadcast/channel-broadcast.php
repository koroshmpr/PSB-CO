<?php
/**
 * Channel broadcast — «انتشار در کانال‌ها».
 *
 * Every newly published article is posted to the Bale / Telegram channels defined in the dashboard
 * (نوشته‌ها ← انتشار در کانال‌ها) or in the mobile panel (/panel/channels/): the featured image, the title,
 * 2–3 paragraphs and inline buttons that link back to the article on the site.
 *
 * Uses the RFQ bots (tokens and API base in the option psb_rfq_channels; load after inc/rfq/rfq.php). The bot
 * must be an admin of each channel with the right to post. Scheduled posts are sent when WP-Cron publishes them.
 * See themes/PSB-CO/CHANNELS.md.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'PSB_BC_VERSION' ) || ! function_exists( 'psb_rfq_bot_call' ) ) {
	return;
}
define( 'PSB_BC_VERSION', '1.0.0' );
define( 'PSB_BC_DIR', __DIR__ );
define( 'PSB_BC_PAGE', 'psb-channel-broadcast' );
/** Company Telegram channel: the default destination on first run (editable in the dashboard / panel). */
define( 'PSB_BC_DEFAULT_TELEGRAM', '@parsswitchboard' );
/** Company Bale channel when Site Setting has no ble.ir link (same RFQ bot). */
define( 'PSB_BC_DEFAULT_BALE', '@psbco' );

require PSB_BC_DIR . '/options.php';
require PSB_BC_DIR . '/compose.php';
require PSB_BC_DIR . '/send.php';
require PSB_BC_DIR . '/rest.php';

if ( is_admin() ) {
	require PSB_BC_DIR . '/admin.php';
}
