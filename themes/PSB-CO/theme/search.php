<?php
/**
 * Search results page — same engine as the instant search (inc/search-route.php).
 * ?s=…&type=<type>&sp=<page>. Always noindex (see wp_robots filter in search-route.php).
 *
 * Tabs: «همه» (one section per type, a few cards each, «مشاهده همه» → that type's tab) and one tab per type
 * (only that type, paginated). Every type uses the site's own card (catalogue, equipment, article, project,
 * service, certificate, letter), so results look like the rest of the site; other types use a compact row.
 *
 * @package bluebox
 */

get_header();

$psb_q     = trim( (string) get_search_query( false ) );
$psb_types = psb_search_types();
$psb_type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification
if ( 'all' !== $psb_type && ! isset( $psb_types[ $psb_type ] ) ) {
	$psb_type = 'all';
}
$psb_page  = max( 1, isset( $_GET['sp'] ) ? absint( $_GET['sp'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
$psb_per   = 12;
$psb_res   = psb_search_run( $psb_q, $psb_type );
$psb_all   = array_sum( $psb_res['counts'] );
$psb_tabs  = psb_search_tabs( $psb_res['counts'] );
$psb_phone = psb_primary_phone();

$psb_url = function ( $args ) use ( $psb_q ) {
	return add_query_arg( array_merge( array( 's' => rawurlencode( $psb_q ) ), $args ), home_url( '/' ) );
};

/**
 * Cards of one type, in that type's own grid.
 *
 * @param string $type Result type.
 * @param array  $hits Hits of that type.
 * @param array  $units Parsed query (for highlighted rows).
 */
$psb_render = function ( $type, $hits, $units ) use ( $psb_types ) {
	$ids = wp_list_pluck( $hits, 'id' );
	switch ( $type ) {
		case 'product':
			echo '<ul class="catalogue-grid grid gap-4 sm:grid-cols-2 sm:gap-6 xl:grid-cols-3" role="list">';
			foreach ( $ids as $id ) {
				echo '<li class="flex">';
				get_template_part( 'template-parts/product/card/product-card', null, array( 'post' => $id, 'class' => 'w-full', 'tag' => 'h3' ) );
				echo '</li>';
			}
			echo '</ul>';
			return;
		case 'equipment':
			if ( function_exists( 'psb_eq_enqueue' ) ) {
				psb_eq_enqueue();
			}
			echo '<ul class="eq-grid" role="list">';
			foreach ( $ids as $id ) {
				echo '<li>';
				get_template_part( 'template-parts/equipment/card', null, array( 'post' => $id ) );
				echo '</li>';
			}
			echo '</ul>';
			return;
	}
	$parts = array(
		'post'            => array( 'template-parts/blog/post-card', array( 'excerpt' => false ) ),
		'portfolio'       => array( 'template-parts/portfolio/project-card', array() ),
		'services'        => array( 'template-parts/services/service-card', array() ),
		'certificates'    => array( 'template-parts/certificates/certificate-card', array() ),
		'customer_letter' => array( 'template-parts/letters/letter-card', array() ),
	);
	if ( isset( $parts[ $type ] ) && locate_template( $parts[ $type ][0] . '.php' ) ) {
		echo '<ul class="grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3" role="list">';
		foreach ( $ids as $id ) {
			echo '<li class="flex">';
			get_template_part( $parts[ $type ][0], null, array_merge( array( 'post' => $id, 'tag' => 'h3', 'class' => 'w-full' ), $parts[ $type ][1] ) );
			echo '</li>';
		}
		echo '</ul>';
		return;
	}
	// Approvals, type tests, pages …: compact rows.
	echo '<ol class="grid gap-2">';
	foreach ( psb_search_items( $hits, $units ) as $it ) {
		echo '<li><article class="card card-hover flex-row items-center gap-3 p-3">';
		echo '<span class="icon-tile !size-11 shrink-0 overflow-hidden !p-0">' . ( $it['thumb'] ? '<img src="' . esc_url( $it['thumb'] ) . '" alt="" width="44" height="44" loading="lazy" decoding="async" class="size-full object-cover">' : psb_icon( $psb_types[ $it['type'] ][1] ?? 'doc', 'size-5' ) ) . '</span>'; // phpcs:ignore
		echo '<div class="min-w-0 flex-1"><h3 class="search-hl text-sm font-bold leading-7 text-dark"><a class="card-link" href="' . esc_url( $it['url'] ) . '">' . $it['title'] . '</a></h3>'; // phpcs:ignore -- escaped + highlighted
		if ( $it['meta'] ) {
			echo '<p class="truncate text-xs text-slate-500">' . $it['metaHtml'] . '</p>'; // phpcs:ignore -- escaped
		}
		echo '</div></article></li>';
	}
	echo '</ol>';
};

get_template_part(
	'template-parts/global/page-hero',
	null,
	array(
		'title'   => $psb_q ? 'نتایج جستجو برای «' . $psb_q . '»' : 'جستجو در سایت',
		'eyebrow' => $psb_q ? psb_fa_num( $psb_all ) . ' نتیجه' : '',
		'class'   => 'page-hero--compact',
	)
);
?>
<section class="pt-6 pb-section-sm">
	<div class="container" data-sr-region>
		<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="flex max-w-3xl gap-2">
			<label for="psb-sr-input" class="sr-only">عبارت جستجو</label>
			<input id="psb-sr-input" class="input" type="search" name="s" value="<?php echo esc_attr( $psb_q ); ?>" placeholder="جستجوی محصول، مقاله یا تأییدیه…" enterkeyhint="search">
			<?php if ( 'all' !== $psb_type ) : ?>
				<input type="hidden" name="type" value="<?php echo esc_attr( $psb_type ); ?>">
			<?php endif; ?>
			<button class="btn btn-primary shrink-0" type="submit"><?php echo psb_icon( 'search' ); // phpcs:ignore ?>جستجو</button>
		</form>

		<?php if ( $psb_all ) : ?>
			<nav class="search-tabs search-tabs--page mt-6" aria-label="نوع نتیجه">
				<a rel="nofollow" class="search-tab" href="<?php echo esc_url( $psb_url( array() ) ); ?>" aria-selected="<?php echo 'all' === $psb_type ? 'true' : 'false'; ?>"<?php echo 'all' === $psb_type ? ' aria-current="page"' : ''; ?>>همه <span><?php echo esc_html( psb_fa_num( $psb_all ) ); ?></span></a>
				<?php foreach ( $psb_tabs as $psb_t ) : ?>
					<a rel="nofollow" class="search-tab" href="<?php echo esc_url( $psb_url( array( 'type' => $psb_t['type'] ) ) ); ?>" aria-selected="<?php echo $psb_t['type'] === $psb_type ? 'true' : 'false'; ?>"<?php echo $psb_t['type'] === $psb_type ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $psb_t['label'] ); ?> <span><?php echo esc_html( psb_fa_num( $psb_t['count'] ) ); ?></span></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'any' === $psb_res['mode'] ) : ?>
				<p class="mt-4 text-sm text-slate-500">نتیجه‌ای با همه کلمات پیدا نشد؛ نزدیک‌ترین نتایج نمایش داده می‌شود.</p>
			<?php endif; ?>

			<?php if ( 'all' === $psb_type ) : ?>
				<?php
				// One section per type, best-matching type first; products show 3–4 cards, others 3.
				$psb_order = array();
				foreach ( $psb_res['hits'] as $psb_i => $psb_h ) {
					if ( ! isset( $psb_order[ $psb_h['type'] ] ) ) {
						$psb_order[ $psb_h['type'] ] = $psb_i;
					}
				}
				$psb_sections = $psb_tabs;
				usort( $psb_sections, static function ( $a, $b ) use ( $psb_order ) { return ( $psb_order[ $a['type'] ] ?? 999 ) <=> ( $psb_order[ $b['type'] ] ?? 999 ); } );
				foreach ( $psb_sections as $psb_t ) :
					$psb_n    = 'equipment' === $psb_t['type'] ? 4 : 3;
					$psb_hits = array_slice( array_values( array_filter( $psb_res['hits'], static function ( $h ) use ( $psb_t ) { return $h['type'] === $psb_t['type']; } ) ), 0, $psb_n );
					?>
					<section class="search-section" aria-labelledby="sr-<?php echo esc_attr( $psb_t['type'] ); ?>">
						<div class="search-section-head">
							<h2 id="sr-<?php echo esc_attr( $psb_t['type'] ); ?>"><?php echo esc_html( $psb_t['label'] ); ?> <span><?php echo esc_html( '(' . psb_fa_num( $psb_t['count'] ) . ')' ); ?></span></h2>
							<?php if ( $psb_t['count'] > count( $psb_hits ) ) : ?>
								<a rel="nofollow" class="link-arrow" href="<?php echo esc_url( $psb_url( array( 'type' => $psb_t['type'] ) ) ); ?>">مشاهده همه <?php echo esc_html( psb_fa_num( $psb_t['count'] ) ); ?> <?php echo psb_icon( 'arrow', 'size-4' ); // phpcs:ignore ?></a>
							<?php endif; ?>
						</div>
						<?php $psb_render( $psb_t['type'], $psb_hits, $psb_res['units'] ); ?>
					</section>
				<?php endforeach; ?>
			<?php else : ?>
				<?php
				$psb_shown = count( $psb_res['hits'] );
				$psb_pages = max( 1, (int) ceil( $psb_shown / $psb_per ) );
				$psb_page  = min( $psb_page, $psb_pages );
				?>
				<div class="mt-6">
					<?php $psb_render( $psb_type, array_slice( $psb_res['hits'], ( $psb_page - 1 ) * $psb_per, $psb_per ), $psb_res['units'] ); ?>
				</div>
				<?php if ( $psb_pages > 1 ) : ?>
					<nav class="mt-8 flex flex-wrap items-center justify-center gap-2" aria-label="صفحه‌بندی نتایج">
						<?php for ( $psb_i = 1; $psb_i <= $psb_pages; $psb_i++ ) : ?>
							<a rel="nofollow" class="flex size-10 items-center justify-center rounded-control border text-sm font-bold <?php echo $psb_i === $psb_page ? 'border-foreground bg-foreground text-white' : 'border-line bg-white text-slate-700 hover:border-slate-700'; ?>"
								href="<?php echo esc_url( $psb_url( array( 'type' => $psb_type, 'sp' => $psb_i ) ) ); ?>" <?php echo $psb_i === $psb_page ? 'aria-current="page"' : ''; ?>>
								<?php echo esc_html( psb_fa_num( $psb_i ) ); ?>
							</a>
						<?php endfor; ?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>

		<?php else : ?>
			<div class="mt-8 rounded-panel border border-line bg-white p-8 text-center">
				<p class="text-h3 font-bold text-dark">
					<?php echo $psb_q ? esc_html( 'نتیجه‌ای برای «' . $psb_q . '» پیدا نشد' ) : 'عبارتی برای جستجو وارد کنید'; ?>
				</p>
				<p class="mt-2 text-sm text-slate-500">املای عبارت را بررسی کنید یا یکی از جستجوهای زیر را امتحان کنید.</p>
				<div class="mt-5 flex flex-wrap justify-center gap-2">
					<?php foreach ( psb_search_popular() as $psb_term ) : ?>
						<a rel="nofollow" class="chip" href="<?php echo esc_url( add_query_arg( 's', rawurlencode( $psb_term ), home_url( '/' ) ) ); ?>"><?php echo esc_html( $psb_term ); ?></a>
					<?php endforeach; ?>
				</div>
				<div class="mt-6 flex flex-wrap justify-center gap-3">
					<a class="btn btn-primary" href="<?php echo esc_url( psb_quote_url() ); ?>">ثبت درخواست استعلام قیمت</a>
					<?php if ( $psb_phone ) : ?>
						<a class="btn btn-secondary" href="<?php echo esc_url( $psb_phone['href'] ); ?>"><?php echo psb_icon( 'phone' ); // phpcs:ignore ?><span class="ltr-num"><?php echo esc_html( psb_fa_num( psb_format_phone( $psb_phone['number'] ) ) ); ?></span></a>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</section>
<script>
/* Tabs, «مشاهده همه» and page numbers swap only the results area (fetch + history), with the plain links as fallback. */
(function () {
	if (!window.fetch || !window.DOMParser || !history.pushState) return;
	var busy = 0, here = location.pathname + location.search;
	function region() { return document.querySelector('[data-sr-region]'); }
	function load(url, push) {
		var r = region(), my = ++busy;
		if (!r) { location.href = url; return; }
		r.classList.add('is-loading');
		fetch(url, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (res) { return res.text(); }).then(function (html) {
			if (my !== busy) return;
			var doc = new DOMParser().parseFromString(html, 'text/html'), next = doc.querySelector('[data-sr-region]');
			if (!next) { location.href = url; return; }
			doc.querySelectorAll('link[rel="stylesheet"]').forEach(function (l) { // cards of a new type may need their stylesheet
				if (l.id && !document.getElementById(l.id)) document.head.appendChild(l.cloneNode());
			});
			r.replaceWith(next);
			document.title = doc.title;
			if (push) { history.pushState({ sr: 1 }, '', url); here = location.pathname + location.search; }
			var tab = next.querySelector('.search-tabs--page [aria-current="page"]');
			if (tab) { tab.focus({ preventScroll: true }); tab.scrollIntoView({ block: 'nearest', inline: 'center' }); }
			var top = next.getBoundingClientRect().top, head = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 72;
			if (top < head) window.scrollTo({ top: top + window.scrollY - head - 12, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
		}).catch(function () { location.href = url; });
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest('[data-sr-region] .search-tabs--page a, [data-sr-region] .search-section-head a, [data-sr-region] nav[aria-label="صفحه‌بندی نتایج"] a');
		if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
		e.preventDefault();
		load(a.href, true);
	});
	window.addEventListener('popstate', function () {
		var now = location.pathname + location.search;
		if (now === here) return; // only the #fragment changed (skip link)
		here = now;
		load(location.href, false);
	});
})();
</script>
<?php
get_footer();
