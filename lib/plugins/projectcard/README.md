# Project cards

Use these block markers in a DokuWiki page. Text and lists between section markers remain ordinary DokuWiki syntax. Omit empty sections and the `LINKS` marker if no real destinations exist.

```text
~~PROJECT:MAGIC — Middleware for collaborative Applications and Global vIrtual Communities~~
~~PERIOD:květen 2015 – duben 2017~~
~~GOAL~~
Project description, with normal [[https://example.org|wiki links]] and lists.
~~ENDGOAL~~
~~TASKS~~
MetaCentrum's contribution.
~~ENDTASKS~~
~~LINKS:https://example.org/info|https://example.org/results~~
~~ENDPROJECT~~
```

Card headings follow the page outline. The card title is one level below the last wiki heading before the card (h2 if there is none), and the Goal and Tasks labels are one level below the title, up to h6. Someone moving through the page by headings then finds each card inside its category (WCAG 1.3.1).

The two `LINKS` slots are Info and Results, in that order. Leave a slot empty if there is no destination: `~~LINKS:|https://example.org/results~~`. Only HTTP(S) URLs are accepted, and a URL that fails the check is left out without a message: percent-encode non-ASCII characters (`%C3%A9`, not `é`) and do not use `|` inside a URL, because it separates the two slots. A marker cannot contain `~`, so write it as `%7E` in a URL; in a project title or period it breaks the marker, which then stays on the page as plain text. Period and section markers are optional. Always close each opened section and card. Keep markers on their own lines and leave a blank line before and after wiki lists.

Labels come from `lang/{cs,en}/lang.php` through `getLang()`, so they follow DokuWiki's UI language. With the translation plugin's `translateui` (enabled in `conf/local.php`, see `conf/local.php.dist`) that is the page's language. `action.php` adds the UI language to DokuWiki's XHTML cache name, so a page rendered once in the other language (for example `do=export_xhtml` with a session language) cannot keep those labels for every reader.

**Requires the reskin template.** The plugin emits markup only; its styling is `lib/tpl/reskin/css/components.css` (CESNET) and the MetaCentrum stylesheets. Under another template the cards render as unstyled HTML.
