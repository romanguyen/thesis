# Branding assets

## MetaCentrum logo

`metacentrum_RGB.svg` is the existing MetaCentrum/CESNET artwork used by this template, with the original grey/orange
fills and a padded `0 0 582.4 200.5` viewBox. The Illustrator export (440 KB, mostly embedded editor data) was reduced
to 8 KB with `npx svgo@3.3.2 --multipass`; paths, fills and viewBox are unchanged and both versions render identically.

The MetaCentrum design repository's `src/assets/metacentrum-logo.svg` has the same artwork with a tighter
`40.8 40.8 500.8 118.9` viewBox, so equal CSS image heights do not give equal visible logo sizes.

The padded viewBox is the manual's protection zone (CESNET design manual 3.5: X = the logotype's x-height). The
header and footer pull it into the container gutter with a negative inline margin; they never crop it.

## Which layout uses which artwork

Top and Left use the original `metacentrum_RGB.svg`. The MetaCentrum style (`style=metacentrum`) uses the reference
header/footer artwork below.

## Reference shell artwork

`reference-metacentrum-logo.svg`, `reference-cesnet-logo.svg` and `reference-einfra-logo.svg` are byte-for-byte
copies of the design project's `src/assets/` files; their hashes are in
[the pinned build manifest](../vendor/metacentrum/manifest.json). No vector paths, viewBoxes or brand colours are
edited. The header uses the design's logo slot with the local image; its monochrome dark-mode filter is a wiki-side
legibility adaptation. The footer's default logos are embedded in the design bundle; the three local images also give
footer output without JavaScript.

## Homepage hero photo

`hero-infrastructure.jpg` (580×326 JPEG, SHA-256
`9a94b5e68ba0bcccd9dba88522aa45da4d2ad964464f5ccf69f88c7c0b53dbc2`) is a byte-for-byte copy of
<https://www.cesnet.cz/gimg/default/2/8/4/284-580-326.jpg>. It is CESNET's own image; the local copy only removes the
runtime dependency on cesnet.cz.

## Assets derived from the CESNET design manual

Derived from the CESNET design manual (`Logo_manual_CESNET.pdf`, version 02/2019, cesnet.cz). MetaCentrum is a
CESNET sub-brand whose colour is Orange `#F27930`.

- `favicon.svg` (manual 10.1): a square with sharp corners in Orange with a white lowercase "c". The glyph is the
  "c" of the orange "cesnet" tag in `reference-metacentrum-logo.svg`, scaled to the square (no new artwork).
  `apple-touch-icon.png` is its 180×180 rendering (`rsvg-convert`).
- `metacentrum_negative.svg` (manual 3.2, two-colour negative for black grounds): `metacentrum_RGB.svg` with the
  grey `#5a5a5a` fill replaced by white; orange tag and squares unchanged. Used by the black footer and the dark-mode
  header.
- `binary-metacentrum.svg` (manual 6.1, binary strip): every letter of "metacentrum" in 7-bit ASCII
  (`1101101 1100101 1110100 1100001 1100011 1100101 1101110 1110100 1110010 1110101 1101101`), 1 = upper square,
  0 = lower square, 5 px squares with a 3 px gap (60 % of the square, as in the manual). The trailing gap is included,
  so the 616×10 tile repeats seamlessly. `binary-m.svg` is the first letter alone (7 squares, no trailing gap).

## Usage rights

The design files are a visual reference, not a new asset licence. This repository grants no additional
redistribution or trademark permission for the MetaCentrum, CESNET or e-INFRA CZ artwork; confirm permission with
CESNET before reusing it elsewhere.
