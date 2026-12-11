<?php
/**
 * Inquiry list: bottom bar (mobile, and floating on desktop when the list has items) + drawer with the list
 * and the RFQ quick form in «parts» mode (js/equipment.js renders the list; js/rfq.js submits it).
 *
 * @package PSB-CO
 */

?>
<div class="sticky-cta eq-bar<?php echo 'single' === psb_eq_context() ? ' eq-bar--single' : ''; ?>" data-eq-bar role="region" aria-label="لیست استعلام">
	<span class="eq-bar-text"><?php echo psb_icon( 'quote', 'size-5 shrink-0 text-slate-500' ); // phpcs:ignore ?><span data-eq-bar-text>لیست استعلام خالی است</span></span>
	<span class="eq-bar-acts"><button type="button" class="btn btn-primary" data-eq-open>مشاهده و ارسال</button><button type="button" class="eq-clear" data-eq-clear aria-label="خالی کردن لیست استعلام" title="خالی کردن لیست" hidden><?php echo psb_icon( 'close', 'size-4' ); // phpcs:ignore ?></button></span>
</div>

<dialog class="eq-drawer" data-eq-drawer aria-labelledby="eq-drawer-title">
	<div class="eq-drawer-head">
		<h2 id="eq-drawer-title" tabindex="-1">لیست استعلام</h2>
		<button type="button" class="eq-drawer-close" data-eq-close aria-label="بستن"><?php echo psb_icon( 'close', 'size-5' ); // phpcs:ignore ?></button>
	</div>
	<div class="eq-drawer-body">
		<ol class="eq-list" data-eq-list></ol>
		<div class="eq-list-empty" data-eq-list-empty>
			<p>هنوز کالایی به لیست اضافه نشده است.</p>
			<p class="text-sm text-slate-500">در جدول «مدل‌ها و استعلام قیمت» هر کالا، تعداد را وارد کنید و «افزودن به لیست» را بزنید.</p>
		</div>
		<div data-eq-form>
			<?php
			get_template_part(
				'template-parts/rfq/quick-form',
				null,
				array(
					'parts' => true,
					'tag'   => 'h3',
					'title' => 'مشخصات تماس',
					'text'  => psb_eq_text( 'drawer_lead' ),
					'class' => 'eq-form',
				)
			);
			?>
		</div>
	</div>
</dialog>
