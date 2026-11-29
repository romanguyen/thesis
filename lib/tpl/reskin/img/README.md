# Branding assets

`metacentrum_RGB.svg` is the pre-existing local MetaCentrum/CESNET artwork used by
this template, with the original gray/orange fills and a padded `0 0 582.4 200.5` viewBox.
The Illustrator export (440 KB, mostly embedded editor data) was reduced to 8 KB with
`npx svgo@3.3.2 --multipass`; paths, fills and viewBox are unchanged and both versions render identically. M2 of the visual alignment plan does
not replace, crop, recolor or import an SVG file.

The supervisor's `metacentrum-design/src/assets/metacentrum-logo.svg` contains the
same brand treatment with a tighter `40.8 40.8 500.8 118.9` viewBox. This explains
why equal CSS image heights do not produce equal visible logo sizes.

The supplied design is a visual reference, not a new asset license. This repository
does not establish additional redistribution or trademark permission. Retain the
existing project's authorization for its current artwork; confirm permission and
provenance with the supervisor/CESNET before importing partner logos or replacements.

## Current layout ownership — 2026-11-14

Top restores the pre-parity `0bd08b9` presentation and original `metacentrum_RGB.svg`; Left also retains the original. MetaCentrum (`style=metacentrum`) now owns the canonical reference header/footer artwork described below.

## Canonical shell artwork — 2026-10-26

Top parity M2 copies `reference-metacentrum-logo.svg`, `reference-cesnet-logo.svg`
and `reference-einfra-logo.svg` byte-for-byte from the supplied design project's
`src/assets/` equivalents. Their source hashes are recorded in
[the pinned build manifest](../vendor/metacentrum/manifest.json). No vector paths,
viewBoxes or brand colors are edited. The header uses the canonical public logo
slot with the local source image; its monochrome dark filter is a wiki-owned
legibility adaptation. Footer default logos are embedded in the canonical bundle;
the three local images also provide no-JavaScript/module-failure footer output.
Existing original/compact assets remain for historical evidence and alternative
layouts. This provenance does not expand the supplied artwork's usage rights.

## Homepage hero photo — 2026-11-26

`hero-infrastructure.jpg` (580×326 JPEG, SHA-256
`9a94b5e68ba0bcccd9dba88522aa45da4d2ad964464f5ccf69f88c7c0b53dbc2`) is a byte-for-byte copy of
<https://www.cesnet.cz/gimg/default/2/8/4/284-580-326.jpg>, which the homepage
hero previously hotlinked from cesnet.cz. It is CESNET's own image; the copy only
removes the runtime dependency and grants no new usage rights.

## CESNET design manual assets — 2026-11-29

Derived from the CESNET design manual (`Logo_manual_CESNET.pdf`, version 02/2019, cesnet.cz). MetaCentrum is a
CESNET sub-brand whose colour is Orange `#F27930`.

- `favicon.svg` (manual 10.1): a square with sharp corners in Orange with a white lowercase "c". The glyph is the
  "c" of the orange "cesnet" tag in `reference-metacentrum-logo.svg`, scaled to the square (no new artwork).
  `apple-touch-icon.png` is its 180×180 rendering (`rsvg-convert`).
- `metacentrum_negative.svg` (manual 3.2, two-colour negative for black grounds): `metacentrum_RGB.svg` with the
  grey `#5a5a5a` fill replaced by white; orange tag and squares unchanged. Used by the black footer and the dark-mode
  header instead of the former `filter: brightness(0) invert(1)`, which turned the whole logo white.
- `binary-metacentrum.svg` (manual 6.1, binary strip): every letter of "metacentrum" in 7-bit ASCII
  (`1101101 1100101 1110100 1100001 1100011 1100101 1101110 1110100 1110010 1110101 1101101`), 1 = upper square,
  0 = lower square, 5 px squares with a 3 px gap (60 % of the square, as in the manual). The trailing gap is included,
  so the 616×10 tile repeats seamlessly. `binary-m.svg` is the first letter alone (7 squares, no trailing gap).

The padded `metacentrum_RGB.svg` viewBox is the manual's protection zone (3.5: X = the logotype's x-height). The
header/footer pull it into the container gutter with a negative inline margin; they never crop it.

This provenance grants no new usage rights; the README's earlier licence note applies.
