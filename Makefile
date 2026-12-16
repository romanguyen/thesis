.PHONY: serve test test-js

# Local wiki at http://localhost:8000; creates the ComboStrap theme link first.
serve:
	@mkdir -p data/combo/theme && ln -sfn ../../../lib/tpl/reskin/combo-theme/bootstrap5 data/combo/theme/bootstrap5
	@php -S localhost:8000 index.php

# Template behaviour tests against the real DokuWiki APIs, in disposable storage.
test:
	@php lib/tpl/reskin/tests/run.php

# Tests of the browser-check helpers (Node.js, no browser needed).
test-js:
	@node lib/tpl/reskin/tests/browser-support.test.mjs
	@node lib/tpl/reskin/tests/browser-transport.test.mjs
