<?php
if (!defined('DOKU_INC')) die();
/** @var array{title:string,description:string,archive_url:string,archive_label:string,cta_label:string,prev_label:string,next_label:string,cards:array<int,array{date:string,date_iso:string,title:string,url:string,image:string,image_whole:bool}>} $model */
/** @var array{inline?:bool,track_id:string} $options Track/control IDs are passed in so that several sliders on one page get unique IDs. */
if ($model['cards'] === []) return;
$inline = $options['inline'] ?? false;
$trackId = $options['track_id'];
?>
<section
    class="reskin-stories<?php echo $inline ? ' reskin-stories--inline' : ''; ?>"
    aria-label="<?php echo hsc($model['title']); ?>">
    <?php if (!$inline) : ?><div class="container-xl"><?php endif; ?>
    <div class="reskin-section-head d-flex justify-content-between gap-3 reskin-section-head--stories">
        <div>
            <h2><?php echo hsc($model['title']); ?></h2>
            <p><?php echo hsc($model['description']); ?></p>
        </div>
        <a
            class="reskin-stories-archive text-decoration-none fw-semibold text-nowrap"
            href="<?php echo hsc($model['archive_url']); ?>">
            <?php echo hsc($model['archive_label']); ?>
        </a>
    </div>

    <div class="reskin-story-carousel position-relative" data-story-slider>
        <div class="reskin-story-viewport">
            <div class="reskin-story-track d-flex gap-3" id="<?php echo hsc($trackId); ?>">
                <?php foreach ($model['cards'] as $card) : ?>
                    <article class="reskin-story-item">
                        <a
                            class="reskin-story-card card h-100 text-decoration-none overflow-hidden"
                            href="<?php echo hsc($card['url']); ?>">
                            <span class="reskin-story-image overflow-hidden<?php echo $card['image_whole'] ? ' reskin-story-image--whole' : ''; ?>"<?php if ($card['image'] !== '') echo ' style="background-image: url(\'' . hsc($card['image']) . '\');"'; ?>></span>
                            <time class="reskin-story-date mb-2 fw-bold lh-1"<?php if ($card['date_iso'] !== '') echo ' datetime="' . hsc($card['date_iso']) . '"'; ?>><?php echo hsc($card['date']); ?></time>
                            <span class="reskin-story-title fw-semibold"><?php echo hsc($card['title']); ?></span>
                            <span class="reskin-story-cta d-inline-flex align-items-center gap-2 fw-semibold text-uppercase mt-auto">
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                <?php echo hsc($model['cta_label']); ?>
                            </span>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (count($model['cards']) > 1) : ?>
            <div class="reskin-story-controls">
                <button
                    class="btn reskin-story-control d-inline-flex align-items-center justify-content-center"
                    type="button"
                    data-story-prev
                    aria-controls="<?php echo hsc($trackId); ?>"
                    aria-label="<?php echo hsc($model['prev_label']); ?>">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                </button>
                <button
                    class="btn reskin-story-control d-inline-flex align-items-center justify-content-center"
                    type="button"
                    data-story-next
                    aria-controls="<?php echo hsc($trackId); ?>"
                    aria-label="<?php echo hsc($model['next_label']); ?>">
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>
    <?php if (!$inline) : ?></div><?php endif; ?>
</section>
