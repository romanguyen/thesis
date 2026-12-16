<?php
if (!defined('DOKU_INC')) die();
/**
 * @var array{design:bool,labels:array{title:string,text:string,allow:string,decline:string}} $model
 * Hidden until js/analytics.js finds no valid stored choice, so without the script nothing shows and nothing is tracked.
 * Allow and Decline carry equal weight. The section is the last child of the site and sticks to the viewport bottom.
 */
$labels = $model['labels'];
?>
<section class="reskin-consent" data-analytics-consent aria-labelledby="reskin-consent-title" tabindex="-1" hidden>
<?php if ($model['design']) : ?>
    <div class="mc-page-container">
        <div class="mc-alert cds--inline-notification cds--inline-notification--low-contrast cds--inline-notification--info cds--inline-notification--hide-close-button">
            <div class="cds--inline-notification__details">
                <svg fill="currentColor" width="20" height="20" viewBox="0 0 32 32" aria-hidden="true" class="cds--inline-notification__icon"><path fill="none" d="M16,8a1.5,1.5,0,1,1-1.5,1.5A1.5,1.5,0,0,1,16,8Zm4,13.875H17.125v-8H13v2.25h1.875v5.75H12v2.25h8Z" data-icon-path="inner-path"></path><path d="M16,2A14,14,0,1,0,30,16,14,14,0,0,0,16,2Zm0,6a1.5,1.5,0,1,1-1.5,1.5A1.5,1.5,0,0,1,16,8Zm4,16.125H12v-2.25h2.875v-5.75H13v-2.25h4.125v8H20Z"></path></svg>
                <div class="cds--inline-notification__text-wrapper">
                    <div
                        class="cds--inline-notification__title"
                        id="reskin-consent-title"><?php echo hsc($labels['title']); ?></div>
                    <div class="cds--inline-notification__subtitle"><?php echo hsc($labels['text']); ?></div>
                    <div class="mc-alert__action reskin-consent-actions">
                        <button
                            type="button"
                            class="mc-btn cds--btn cds--btn--sm cds--layout--size-sm cds--btn--tertiary"
                            data-consent="granted"><?php echo hsc($labels['allow']); ?></button>
                        <button
                            type="button"
                            class="mc-btn cds--btn cds--btn--sm cds--layout--size-sm cds--btn--tertiary"
                            data-consent="denied"><?php echo hsc($labels['decline']); ?></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php else : ?>
    <div class="container-xl d-flex flex-column flex-md-row align-items-md-center gap-3">
        <div class="flex-grow-1">
            <p class="reskin-consent-title mb-1" id="reskin-consent-title"><?php echo hsc($labels['title']); ?></p>
            <p class="mb-0 small"><?php echo hsc($labels['text']); ?></p>
        </div>
        <div class="reskin-consent-actions d-flex flex-wrap gap-2 flex-shrink-0">
            <button
                type="button"
                class="btn btn-outline-secondary"
                data-consent="granted"><?php echo hsc($labels['allow']); ?></button>
            <button
                type="button"
                class="btn btn-outline-secondary"
                data-consent="denied"><?php echo hsc($labels['decline']); ?></button>
        </div>
    </div>
<?php endif; ?>
</section>
