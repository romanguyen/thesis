<?php
if (!defined('DOKU_INC')) die();
/** @var array{content_html:string,label:string,image_url:string,image_alt:string} $model Trusted native HTML; plain image attributes. */
/** @var array{inline?:bool} $options Inline: inside the Left layout's content column, beside the sidebar. */
$inline = $options['inline'] ?? false;
?>
<section
    class="reskin-hero overflow-hidden<?php echo $inline ? ' reskin-hero--inline' : ''; ?>"
    aria-label="<?php echo hsc($model['label']); ?>">
    <div class="<?php echo $inline ? '' : 'container-xl'; ?>">
        <div class="row align-items-center g-4">
            <div class="col-12 col-lg-7">
                <div class="reskin-hero-content">
                    <?php echo $model['content_html']; ?>
                </div>
            </div>
            <div class="col-12 col-lg-5">
                <div class="reskin-hero-card position-relative d-flex align-items-center justify-content-center gap-4 overflow-hidden">
                    <img
                        class="reskin-hero-image position-absolute h-100 object-fit-cover z-1"
                        src="<?php echo hsc($model['image_url']); ?>"
                        alt="<?php echo hsc($model['image_alt']); ?>"
                    >
                </div>
                <?php // CESNET manual 6.1: the binary strip of "metacentrum" sits under the picture like the squares under the logotype. ?>
                <div class="reskin-binary-strip reskin-hero-strip" aria-hidden="true"></div>
            </div>
        </div>
    </div>
</section>
