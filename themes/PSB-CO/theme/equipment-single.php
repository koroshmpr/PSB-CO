<?php
/**
 * Single equipment item («تجهیزات و قطعات برق»): stock item with a table of models, not a made-to-order panel.
 * Hero (line illustration + real-photo thumbnails, brand, stock badge, facts) · «مدل‌ها و استعلام قیمت» table
 * (filters, status, price when set, qty + «افزودن به لیست») · «تصاویر واقعی» · description · related items.
 * The inquiry bar/drawer is printed in wp_footer (inc/equipment/frontend.php). Loaded via template_include.
 *
 * @package PSB-CO
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	$psb_id     = get_the_ID();
	$psb_title  = get_the_title();
	$psb_kind   = psb_eq_kind( $psb_id );
	$psb_rows   = psb_eq_rows( $psb_id );
	$psb_cols   = array_filter( // a column without any value is not shown.
		psb_eq_columns( $psb_kind ),
		static function ( $c ) use ( $psb_rows ) {
			return (bool) array_filter( array_map( 'strval', array_column( $psb_rows, $c ) ), 'strlen' );
		},
		ARRAY_FILTER_USE_KEY
	);
	// Label data known for less than half of the models (mixed MCB pages): shown under the model name, not as mostly empty columns.
	$psb_sparse = array();
	foreach ( array( 'mcb' => array( 'curve', 'ka', 'volt' ), 'breaker' => array( 'spec' ) )[ $psb_kind ] ?? array() as $psb_c ) {
		if ( isset( $psb_cols[ $psb_c ] ) && 2 * count( array_filter( array_column( $psb_rows, $psb_c ), 'strlen' ) ) < count( $psb_rows ) ) {
			$psb_sparse[] = $psb_c;
			unset( $psb_cols[ $psb_c ] );
		}
	}
	$psb_brands = psb_eq_brands( $psb_id );
	if ( count( $psb_brands ) < 2 ) {
		unset( $psb_cols['brand'] ); // one brand for all models: shown once, in the facts.
	}
	if ( ! $psb_cols ) {
		$psb_cols = array( 'code' => 'مدل' ); // a single model without specs: the item name.
	}
	$psb_sum    = psb_eq_summary( $psb_id );
	$psb_pcat   = psb_product_primary_cat( $psb_id );
	$psb_phone  = psb_primary_phone();
	$psb_short  = trim( wp_strip_all_tags( get_the_excerpt() ) );
	$psb_priced = $psb_sum['priced'] > 0;
	$psb_url    = get_permalink();

	// Real warehouse photos (featured + gallery) → hero thumbnails + «تصاویر واقعی».
	$psb_product = wc_get_product( $psb_id );
	$psb_images  = array_values( array_unique( array_filter( array_map( 'intval', array_merge( array( get_post_thumbnail_id( $psb_id ) ), $psb_product ? $psb_product->get_gallery_image_ids() : array() ) ) ) ) );
	$psb_images  = array_values( array_filter( $psb_images, 'wp_attachment_is_image' ) );
	if ( $psb_images ) {
		psb_lightbox();
	}

	// Filters (rotary: current + series; MCB: poles when more than one).
	$psb_filters = array();
	if ( 'rotary' === $psb_kind ) {
		$psb_filters['desc']    = array( 'نوع', array() ); // e.g. selector page: ۷-position volt / ۴-position volt / amp / discrepancy.
		$psb_filters['current'] = array( 'جریان', array() );
		$psb_filters['series']  = array( 'سری', array() );
	} elseif ( 'mcb' === $psb_kind ) {
		$psb_filters['poles']   = array( 'قطب', array() );
		$psb_filters['brand']   = array( 'برند', array() );
		$psb_filters['current'] = array( 'جریان نامی', array() );
	} else {
		foreach ( array( 'desc' => 'نوع', 'power' => 'توان', 'poles' => 'قطب' ) as $psb_k => $psb_l ) {
			if ( isset( $psb_cols[ $psb_k ] ) ) {
				$psb_filters[ $psb_k ] = array( $psb_l, array() );
			}
		}
	}
	if ( isset( $psb_cols['brand'] ) ) {
		$psb_filters = array_merge( $psb_filters, array( 'brand' => array( 'برند', array() ) ) );
	} else {
		unset( $psb_filters['brand'] );
	}
	foreach ( $psb_rows as $psb_r ) {
		foreach ( $psb_filters as $psb_k => $psb_f ) {
			$psb_v = (string) ( $psb_r[ $psb_k ] ?? '' );
			if ( '' !== $psb_v ) {
				$psb_filters[ $psb_k ][1][ $psb_v ] = 'poles' === $psb_k ? psb_eq_poles( $psb_v ) : psb_eq_cell( $psb_kind, array( $psb_k => $psb_v ), $psb_k );
			}
		}
	}
	foreach ( $psb_filters as $psb_k => $psb_f ) {
		if ( count( $psb_f[1] ) < 2 || count( $psb_f[1] ) > ( in_array( $psb_k, array( 'brand', 'current' ), true ) ? 40 : 14 ) ) { // one value: nothing to filter; very many: search does it better.
			unset( $psb_filters[ $psb_k ] );
			continue;
		}
		uksort( $psb_filters[ $psb_k ][1], static function ( $a, $b ) {
			return (float) $a <=> (float) $b ?: strcmp( $a, $b );
		} );
	}

	$psb_facts = array();
	if ( $psb_brands ) {
		$psb_facts[] = array( 'seal', count( $psb_brands ) > 1 ? 'برندها' : 'برند', psb_eq_val( psb_eq_brand_line( $psb_id, 4 ) ) );
	}
	$psb_facts[] = array( 'grid', 'مدل‌ها', esc_html( psb_fa_num( $psb_sum['rows'] ) . ' مدل، ' . psb_fa_num( $psb_sum['in'] ) . ' مدل موجود در انبار' ) );
	if ( $psb_sum['amps'] ) {
		$psb_facts[] = array( 'bolt', 'جریان نامی', esc_html( $psb_sum['amps'] ) );
	}
	if ( $psb_sum['ka'] && 'mcb' === $psb_kind ) {
		$psb_facts[] = array( 'shield', 'قدرت قطع', psb_eq_val( $psb_sum['ka'] ) );
	}
	$psb_cond = (string) get_post_meta( $psb_id, '_psb_eq_condition', true );
	$psb_deliv = (string) get_post_meta( $psb_id, '_psb_eq_delivery', true );
	if ( '' !== $psb_cond ) {
		$psb_facts[] = array( 'check', 'وضعیت کالا', esc_html( $psb_cond ) );
	}
	if ( '' !== $psb_deliv ) {
		$psb_facts[] = array( 'clock', 'تحویل', esc_html( $psb_deliv ) );
	}
	?>

	<section class="page-hero page-hero--light">
		<div class="container">
			<?php get_template_part( 'template-parts/global/breadcrumb' ); ?>
			<div class="mt-5 grid items-start gap-8 lg:grid-cols-12 lg:gap-6">
				<div class="min-w-0 lg:col-span-6 lg:pe-6">
					<div class="flex flex-wrap items-center gap-2">
						<?php if ( $psb_pcat ) : ?>
							<span class="eyebrow"><?php echo esc_html( $psb_pcat->name ); ?></span>
						<?php endif; ?>
						<?php echo psb_eq_stock_badge( $psb_id ); // phpcs:ignore ?>
					</div>
					<h1 class="page-hero-title"><?php echo psb_lat( $psb_title ); // phpcs:ignore -- escaped in helper ?></h1>
					<?php if ( $psb_short ) : ?>
						<p class="page-hero-lead"><?php echo psb_lat( $psb_short ); // phpcs:ignore ?></p>
					<?php endif; ?>
					<dl class="product-facts mt-6">
						<?php foreach ( $psb_facts as $psb_f ) : ?>
							<div class="product-fact">
								<dt><?php echo psb_icon( $psb_f[0], 'size-5 shrink-0 text-slate-500' ); // phpcs:ignore ?><span><?php echo esc_html( $psb_f[1] ); ?></span></dt>
								<dd><?php echo $psb_f[2]; // phpcs:ignore -- escaped above ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
					<div class="mt-7 flex flex-wrap gap-3">
						<a class="btn btn-primary btn-lg max-sm:w-full" href="#models">انتخاب مدل و استعلام قیمت <?php echo psb_icon( 'arrow', 'btn-arrow -rotate-90' ); // phpcs:ignore ?></a>
						<?php if ( $psb_phone ) : ?>
							<a class="btn btn-outline btn-lg max-sm:w-full" href="<?php echo esc_url( $psb_phone['href'] ); ?>"><?php echo psb_icon( 'phone' ); // phpcs:ignore ?><span dir="ltr"><?php echo esc_html( psb_fa_num( psb_format_phone( $psb_phone['number'] ) ) ); ?></span></a>
						<?php endif; ?>
					</div>
				</div>

				<div class="min-w-0 max-lg:order-first lg:col-span-6">
					<div class="product-gallery-main flex items-center justify-center text-slate-300"><?php echo psb_placeholder_img( psb_placeholder_key( $psb_id ), array( 'class' => 'size-full', 'alt' => $psb_title, 'loading' => 'eager', 'fetchpriority' => 'high' ) ); // phpcs:ignore ?></div>
					<?php if ( $psb_images ) : ?>
						<div class="eq-thumbs" aria-label="تصاویر واقعی کالا">
							<?php foreach ( array_slice( $psb_images, 0, 4 ) as $psb_n => $psb_iid ) : ?>
								<button type="button" class="eq-thumb" data-lightbox="<?php echo esc_url( wp_get_attachment_image_url( $psb_iid, 'full' ) ); ?>" data-lightbox-title="<?php echo esc_attr( $psb_title ); ?>" data-lightbox-group="eq-photos" data-lightbox-nofull>
									<?php echo psb_image( $psb_iid, 'thumbnail', array( 'alt' => $psb_title . ' — عکس واقعی ' . psb_fa_num( $psb_n + 1 ), 'class' => 'size-full object-cover' ) ); // phpcs:ignore ?>
								</button>
							<?php endforeach; ?>
							<span class="eq-thumbs-label"><?php echo psb_icon( 'eye', 'size-4' ); // phpcs:ignore ?>عکس واقعی کالا</span>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</section>

	<div class="container pt-6 pb-section-sm lg:pt-10 lg:pb-section">
		<section id="models" class="scroll-mt-32" aria-labelledby="eq-models-title" data-eq-models>
			<div class="eq-models-head">
				<div>
					<h2 id="eq-models-title" class="section-title">مدل‌ها و استعلام قیمت</h2>
					<p class="mt-2 text-[0.9375rem] leading-7 text-slate-600"><?php echo esc_html( psb_eq_text( 'models_lead' ) ); ?></p>
				</div>
				<p class="eq-count" data-eq-shown><?php echo esc_html( psb_fa_num( count( $psb_rows ) ) ); ?> مدل</p>
			</div>

			<?php
			// Counts per filter value (side panel / sheet).
			$psb_fcount = array();
			foreach ( $psb_rows as $psb_r ) {
				foreach ( array_keys( $psb_filters ) as $psb_k ) {
					$psb_v = (string) ( $psb_r[ $psb_k ] ?? '' );
					$psb_fcount[ $psb_k ][ $psb_v ] = ( $psb_fcount[ $psb_k ][ $psb_v ] ?? 0 ) + 1;
				}
			}
			$psb_side = count( $psb_rows ) > 3; // a search / filter column only pays off with more than a few models.
			?>
			<div class="eq-models-grid<?php echo $psb_side ? ' has-side' : ''; ?>">
			<?php if ( $psb_side ) : ?>
				<div class="eq-side">
					<div class="eq-side-list" data-eq-sidelist hidden>
						<span><?php echo psb_icon( 'quote', 'size-5 shrink-0 text-slate-500' ); // phpcs:ignore ?><b data-eq-bar-text></b></span>
						<span class="eq-bar-acts"><button type="button" class="btn btn-primary btn-sm" data-eq-open>مشاهده و ارسال</button><button type="button" class="eq-clear" data-eq-clear aria-label="خالی کردن لیست استعلام" title="خالی کردن لیست" hidden><?php echo psb_icon( 'close', 'size-4' ); // phpcs:ignore ?></button></span>
					</div>
					<label class="eq-fsearch eq-only-desk eq-side-search"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="کد یا نوع مدل…" autocomplete="off"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label>
					<dialog class="eq-fsheet<?php echo $psb_filters ? '' : ' eq-fsheet--mobile-only'; // no filter groups: desktop keeps only the search box ?>" data-eq-fsheet data-unit="مدل" aria-labelledby="eq-filter-title">
						<div class="eq-fsheet-head">
							<h2 id="eq-filter-title" tabindex="-1"><span class="lg:hidden">جستجو و فیلتر مدل‌ها</span><span class="max-lg:hidden">فیلتر مدل‌ها</span></h2>
							<button type="button" class="eq-freset" data-eq-freset hidden>پاک کردن</button>
							<button type="button" class="eq-drawer-close eq-fsheet-close" data-eq-fclose aria-label="بستن"><?php echo psb_icon( 'close', 'size-5' ); // phpcs:ignore ?></button>
						</div>
						<div class="eq-fsheet-body">
							<label class="eq-fsearch eq-only-mob"><span class="sr-only">جستجو</span><?php echo psb_icon( 'search', 'size-4' ); // phpcs:ignore ?><input type="search" data-eq-fq placeholder="کد یا نوع مدل…" autocomplete="off" enterkeyhint="search"><button type="button" class="eq-fsearch-x" data-eq-fqx aria-label="پاک کردن جستجو" hidden>×</button></label>
							<?php foreach ( $psb_filters as $psb_k => $psb_f ) : ?>
								<fieldset class="eq-fgroup eq-fbrands<?php echo 'desc' === $psb_k ? ' is-wide' : ''; ?>">
									<legend class="eq-fgroup-h"><?php echo esc_html( $psb_f[0] ); ?></legend>
									<?php foreach ( $psb_f[1] as $psb_v => $psb_l ) : ?>
										<label class="eq-fcheck"><input type="checkbox" value="<?php echo esc_attr( $psb_v ); ?>" data-eq-fgroup="<?php echo esc_attr( $psb_k ); ?>"><span class="eq-fcheck-box" aria-hidden="true"></span><span class="eq-fcheck-label"><?php echo psb_eq_val( $psb_l ); // phpcs:ignore ?></span><em><?php echo esc_html( psb_fa_num( $psb_fcount[ $psb_k ][ $psb_v ] ?? 0 ) ); ?></em></label>
									<?php endforeach; ?>
								</fieldset>
							<?php endforeach; ?>
						</div>
						<div class="eq-fsheet-foot">
							<button type="button" class="btn btn-primary btn-block" data-eq-fclose data-eq-fapply>نمایش <?php echo esc_html( psb_fa_num( count( $psb_rows ) ) ); ?> مدل</button>
						</div>
					</dialog>
				</div>
			<?php endif; ?>
			<div class="eq-models-main">
			<?php if ( $psb_side ) : ?>
				<div class="eq-ftoolbar eq-ftoolbar--mobile">
					<button type="button" class="eq-fbar" data-eq-fopen aria-haspopup="dialog">
						<span class="eq-fbar-icon"><?php echo psb_icon( 'filter', 'size-5' ); // phpcs:ignore ?></span>
						<span class="eq-fbar-text"><small>جستجو و فیلتر</small><b><?php echo esc_html( 'mcb' === $psb_kind ? 'کد، قطب' : ( 'rotary' === $psb_kind ? 'کد، جریان، سری' : 'نوع، مشخصات، برند' ) ); ?></b></span>
						<b class="eq-fbtn-n" data-eq-fcount hidden></b>
						<span class="eq-fbar-count" data-eq-shown><?php echo esc_html( psb_fa_num( count( $psb_rows ) ) ); ?> مدل</span>
						<?php echo psb_icon( 'chevron', 'size-4 eq-fbar-chev' ); // phpcs:ignore ?>
					</button>
				</div>
			<?php endif; ?>
			<div class="eq-table-wrap">
				<table class="eq-table">
					<caption class="sr-only">مدل‌های <?php echo esc_html( $psb_title ); ?></caption>
					<thead>
						<tr>
							<?php foreach ( $psb_cols as $psb_label ) : ?>
								<th scope="col"><?php echo esc_html( $psb_label ); ?></th>
							<?php endforeach; ?>
							<th scope="col">وضعیت</th>
							<?php if ( $psb_priced ) : ?>
								<th scope="col">قیمت</th>
							<?php endif; ?>
							<th scope="col" class="eq-th-act">تعداد</th>
						</tr>
					</thead>
					<tbody>
						<?php
						// Every model gets a photo box: its own photo, or the item's line illustration (owner, 2026-12-11).
						$psb_any_pic = true;
						$psb_ill_url = psb_placeholder_url( psb_placeholder_key( $psb_id ), 'svg', true );
						$psb_max     = count( $psb_rows ) > 32 ? 24 : 0; // long tables: the rest opens with «نمایش … مدل دیگر», search and filters always cover all.
						foreach ( $psb_rows as $psb_i => $psb_r ) :
							$psb_label = psb_eq_row_label( $psb_kind, $psb_r );
							$psb_off   = 'out' === $psb_r['status'];
							$psb_data  = '';
							foreach ( array_keys( $psb_filters ) as $psb_k ) {
								$psb_data .= ' data-f-' . $psb_k . '="' . esc_attr( (string) ( $psb_r[ $psb_k ] ?? '' ) ) . '"';
							}
							?>
							<tr class="eq-row<?php echo ( $psb_off ? ' is-out' : '' ) . ( $psb_max && $psb_i >= $psb_max ? ' eq-over' : '' ); ?>" data-f-q="<?php echo esc_attr( $psb_label . ' ' . ( $psb_r['series'] ?? '' ) . ' ' . ( $psb_r['note'] ?? '' ) . ' ' . psb_eq_brand_aliases( $psb_r['brand'] ?? '' ) ); ?>" data-eq-row data-pid="<?php echo esc_attr( $psb_id ); ?>" data-key="<?php echo esc_attr( $psb_r['key'] ); ?>" data-title="<?php echo esc_attr( $psb_title ); ?>" data-label="<?php echo esc_attr( $psb_label ); ?>" data-url="<?php echo esc_url( $psb_url ); ?>"<?php echo $psb_data; // phpcs:ignore ?>>
								<?php
								$psb_first = true;
								foreach ( $psb_cols as $psb_c => $psb_cl ) :
									$psb_val = psb_eq_cell( $psb_kind, $psb_r, $psb_c );
									if ( $psb_first && '' === $psb_val ) {
										$psb_val = psb_eq_row_label( $psb_kind, $psb_r, false ); // no code on the label: name the model by its specs,
										$psb_val = '' !== $psb_val ? $psb_val : ( '' !== $psb_label ? $psb_label : $psb_title ); // else by its brand or the item name.
									}
									?>
									<?php $psb_pics = $psb_first ? array_values( array_filter( array_map( 'absint', (array) ( $psb_r['images'] ?? array() ) ), 'wp_attachment_is_image' ) ) : array(); ?>
									<td data-th="<?php echo esc_attr( $psb_cl ); ?>"<?php echo $psb_first ? ' class="eq-td-main' . ( $psb_pics ? ' has-pic' : '' ) . '"' : ( '' === $psb_val ? ' class="is-empty"' : '' ); ?>>
										<?php $psb_box = $psb_first && $psb_any_pic; ?>
										<?php if ( $psb_box ) : ?><div class="eq-main-wrap"><?php endif; ?>
										<?php if ( $psb_box && ! $psb_pics ) : ?>
											<span class="eq-pic eq-pic--none" aria-hidden="true"><img src="<?php echo esc_url( $psb_ill_url ); ?>" alt="" class="eq-pic-img" loading="lazy" width="52" height="52"></span>
										<?php endif; ?>
										<?php if ( $psb_pics ) : // model photos: thumbnail + «n عکس» open the lightbox (one gallery per model). ?>
											<?php
											$psb_pg  = 'eq-' . $psb_r['key'];
											$psb_alt = $psb_title . ' — ' . $psb_label;
											?>
											<button type="button" class="eq-pic" data-lightbox="<?php echo esc_url( wp_get_attachment_image_url( $psb_pics[0], 'large' ) ); ?>" data-lightbox-title="<?php echo esc_attr( $psb_alt ); ?>" data-lightbox-group="<?php echo esc_attr( $psb_pg ); ?>" data-lightbox-nofull aria-label="<?php echo esc_attr( 'عکس ' . $psb_label ); ?>">
												<?php echo wp_get_attachment_image( $psb_pics[0], 'thumbnail', false, array( 'alt' => $psb_alt, 'loading' => 'lazy', 'class' => 'eq-pic-img' ) ); ?>
											</button>
										<?php endif; ?>
										<span class="eq-main-text">
											<span class="eq-cell"><?php echo '' !== $psb_val ? psb_eq_val( $psb_val ) : '<span class="text-slate-400">—</span>'; // phpcs:ignore ?></span>
											<?php
											$psb_notes = array();
											if ( $psb_first ) {
												foreach ( $psb_sparse as $psb_s ) {
													if ( ! empty( $psb_r[ $psb_s ] ) ) {
														$psb_notes[] = ( 'curve' === $psb_s ? 'منحنی ' : '' ) . psb_eq_val( $psb_r[ $psb_s ] );
													}
												}
												if ( ! empty( $psb_r['note'] ) ) {
													$psb_notes[] = psb_eq_val( $psb_r['note'] );
												}
											}
											if ( $psb_notes ) :
												?>
												<small class="eq-note"><?php echo implode( '، ', $psb_notes ); // phpcs:ignore -- escaped in psb_eq_val(). ?></small>
											<?php endif; ?>
											<?php if ( count( $psb_pics ) > 1 ) : ?>
												<button type="button" class="eq-pic-more" data-eq-picmore><?php echo psb_icon( 'eye', 'size-4' ); // phpcs:ignore ?><?php echo esc_html( psb_fa_num( count( $psb_pics ) ) . ' عکس' ); ?></button>
												<?php foreach ( array_slice( $psb_pics, 1 ) as $psb_pid2 ) : ?>
													<button type="button" hidden data-lightbox="<?php echo esc_url( wp_get_attachment_image_url( $psb_pid2, 'large' ) ); ?>" data-lightbox-title="<?php echo esc_attr( $psb_alt ); ?>" data-lightbox-group="<?php echo esc_attr( $psb_pg ); ?>" data-lightbox-nofull tabindex="-1"></button>
												<?php endforeach; ?>
											<?php endif; ?>
										</span>
										<?php if ( $psb_box ) : ?></div><?php endif; ?>
									</td>
									<?php
									$psb_first = false;
								endforeach;
								?>
								<td data-th="وضعیت"><span class="eq-status eq-status--<?php echo esc_attr( $psb_r['status'] ); ?>"><i aria-hidden="true"></i><?php echo esc_html( psb_eq_statuses()[ $psb_r['status'] ] ); ?></span></td>
								<?php if ( $psb_priced ) : ?>
									<td data-th="قیمت" class="eq-td-price"><?php echo $psb_r['price'] ? psb_eq_price_html( $psb_r ) : '<span class="text-slate-500">استعلام قیمت</span>'; // phpcs:ignore ?></td>
								<?php endif; ?>
								<td class="eq-td-act">
									<?php if ( ! $psb_off ) : ?>
										<div class="eq-act">
											<div class="eq-qty" role="group" aria-label="تعداد">
												<button type="button" class="eq-qty-btn" data-eq-step="1" aria-label="افزایش">+</button>
												<input class="eq-qty-in" type="text" inputmode="numeric" dir="ltr" value="1" maxlength="5" aria-label="تعداد <?php echo esc_attr( $psb_label ); ?>">
												<button type="button" class="eq-qty-btn" data-eq-step="-1" aria-label="کاهش">−</button>
											</div>
											<button type="button" class="btn btn-outline eq-add" data-eq-add aria-pressed="false"><span class="eq-add-off"><?php echo psb_icon( 'quote', 'size-4' ); // phpcs:ignore ?>افزودن به لیست</span><span class="eq-add-on"><?php echo psb_icon( 'check', 'size-4' ); // phpcs:ignore ?>در لیست</span></button>
										</div>
									<?php else : ?>
										<span class="text-sm text-slate-500">فعلاً ارائه نمی‌شود</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $psb_max ) : ?>
					<button type="button" class="eq-more" data-eq-more><?php echo esc_html( 'نمایش ' . psb_fa_num( count( $psb_rows ) - $psb_max ) . ' مدل دیگر' ); ?><?php echo psb_icon( 'chevron', 'size-4' ); // phpcs:ignore ?></button>
					<noscript><style>.eq-over{display:revert!important}.eq-more{display:none!important}</style></noscript>
				<?php endif; ?>
				<p class="eq-empty" data-eq-empty hidden>مدلی با این جستجو یا فیلتر پیدا نشد.</p>
			</div>
			<p class="eq-foot-note"><?php echo esc_html( psb_eq_text( $psb_priced ? 'note_priced' : 'note_quote' ) . ( $psb_sum['off'] ? ' ' . psb_eq_text( 'note_sale' ) : '' ) ); ?></p>
			</div>
			</div>
		</section>

		<div class="inner-grid mt-12">
			<div class="inner-main">
				<?php if ( $psb_images ) : ?>
					<div id="photos" class="scroll-mt-32">
						<?php get_template_part( 'template-parts/portfolio/gallery-rail', null, array( 'images' => $psb_images, 'title' => 'تصاویر واقعی', 'alt' => $psb_title, 'id' => 'eq-photos-title' ) ); ?>
					</div>
				<?php endif; ?>
				<?php if ( '' !== trim( (string) get_post_field( 'post_content', $psb_id ) ) ) : ?>
					<section id="about" class="mt-12 scroll-mt-32" aria-labelledby="eq-about-title">
						<h2 id="eq-about-title" class="section-title mb-6">درباره این کالا</h2>
						<div class="article-prose"><?php echo psb_lat_content( apply_filters( 'the_content', get_the_content() ) ); // phpcs:ignore -- filtered post content ?></div>
					</section>
				<?php endif; ?>
			</div>
			<aside class="inner-aside max-lg:hidden" aria-label="لیست استعلام">
				<div class="panel eq-aside" data-eq-aside>
					<p class="panel-title">لیست استعلام</p>
					<p class="text-[0.9375rem] leading-8 text-slate-600" data-eq-aside-text>هنوز کالایی به لیست اضافه نشده است.</p>
					<button type="button" class="btn btn-primary btn-block mt-5" data-eq-open>مشاهده لیست و ارسال</button>
					<?php if ( $psb_phone ) : ?>
						<a class="link-arrow mt-4" href="<?php echo esc_url( $psb_phone['href'] ); ?>">تماس با فروش: <span dir="ltr"><?php echo esc_html( psb_fa_num( psb_format_phone( $psb_phone['number'] ) ) ); ?></span></a>
					<?php endif; ?>
				</div>
			</aside>
		</div>
	</div>

	<?php
	// Other items of the same equipment category.
	$psb_others = $psb_pcat ? get_posts(
		array(
			'post_type'    => 'product',
			'post_status'  => psb_catalogue_statuses(),
			'numberposts'  => 8, // phones swipe through all; desktop shows 4.
			'post__not_in' => array( $psb_id ),
			'orderby'      => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			'tax_query'    => array( array( 'taxonomy' => 'product_cat', 'terms' => $psb_pcat->term_id ) ), // phpcs:ignore
		)
	) : array();
	if ( $psb_others ) :
		?>
		<section class="border-t border-line bg-white py-section-sm" aria-labelledby="eq-more-title">
			<div class="container">
				<?php
				get_template_part(
					'template-parts/global/section-head',
					null,
					array(
						'id'    => 'eq-more-title',
						'title' => 'سایر ' . $psb_pcat->name . '‌ها',
						'link'  => array( 'url' => get_term_link( $psb_pcat ), 'label' => 'همه ' . $psb_pcat->name . '‌ها' ),
					)
				);
				?>
				<ul class="rel-rail rel-rail--4" role="list">
					<?php foreach ( $psb_others as $psb_p ) : ?>
						<li><?php get_template_part( 'template-parts/equipment/card', null, array( 'post' => $psb_p->ID ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
		<?php
	endif;
endwhile;

get_footer();
