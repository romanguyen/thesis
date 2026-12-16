<?php

use dokuwiki\Extension\SyntaxPlugin;

/**
 * Block-level markers for editable project cards. Descriptions remain native wiki text.
 */
class syntax_plugin_projectcard extends SyntaxPlugin
{
    public function getType()
    {
        return 'substition';
    }

    public function getPType()
    {
        return 'block';
    }

    public function getSort()
    {
        return 155;
    }

    public function connectTo($mode)
    {
        $this->Lexer->addSpecialPattern(
            '~~(?:PROJECT:[^~\r\n]+|PERIOD:[^~\r\n]+|GOAL|ENDGOAL|TASKS|ENDTASKS|LINKS:[^~\r\n]*|ENDPROJECT)~~',
            $mode,
            'plugin_projectcard'
        );
    }

    public function handle($match, $state, $pos, Doku_Handler $handler)
    {
        $content = substr($match, 2, -2);
        $parts = explode(':', $content, 2);
        $marker = strtoupper($parts[0]);
        $data = [$marker, $parts[1] ?? ''];
        // Heading levels come from the calls read so far on this page, so they are fixed in the cached instructions.
        if ($marker === 'PROJECT') {
            $data[] = $this->titleLevel($handler->calls);
        }
        if ($marker === 'GOAL' || $marker === 'TASKS') {
            $data[] = $this->sectionLevel($handler->calls);
        }
        return $data;
    }

    /**
     * A card title is one level below the last wiki heading before it, so the heading outline places each card
     * inside its category (WCAG 1.3.1). With no heading before it, the card sits directly under the page title.
     */
    private function titleLevel(array $calls): int
    {
        for ($i = count($calls) - 1; $i >= 0; $i--) {
            if ($calls[$i][0] === 'header') {
                return min($calls[$i][1][1] + 1, 6);
            }
        }
        return 2;
    }

    /** Section labels are one level below the title of their card. */
    private function sectionLevel(array $calls): int
    {
        for ($i = count($calls) - 1; $i >= 0; $i--) {
            [$name, $args] = $calls[$i];
            if ($name === 'plugin' && $args[0] === 'projectcard' && $args[1][0] === 'PROJECT') {
                return min($args[1][2] + 1, 6);
            }
            if ($name === 'header') {
                return min($args[1] + 2, 6);
            }
        }
        return 3;
    }

    public function render($format, Doku_Renderer $renderer, $data)
    {
        if ($format !== 'xhtml') {
            return false;
        }

        // Instructions cached before heading levels were recorded lack them and keep the former h3/h4.
        switch ($data[0]) {
            case 'PROJECT':
                $renderer->doc .= $this->renderHeader(trim($data[1]), $data[2] ?? 3);
                break;
            case 'PERIOD':
                $renderer->doc .=
                    '<div class="reskin-project-period"><span>' .
                    hsc($this->getLang('period')) .
                    '</span><span>' .
                    hsc(trim($data[1])) .
                    '</span></div>';
                break;
            case 'GOAL':
            case 'TASKS':
                $renderer->doc .= $this->renderSection($this->getLang(strtolower($data[0])), $data[2] ?? 4);
                break;
            case 'ENDGOAL':
            case 'ENDTASKS':
                $renderer->doc .= '</section>';
                break;
            case 'LINKS':
                $renderer->doc .= $this->renderActions($data[1]);
                break;
            case 'ENDPROJECT':
                $renderer->doc .= '</article>';
                break;
        }

        return true;
    }

    private function renderHeader(string $title, int $level): string
    {
        $anchor = 'project-' . substr(sha1($title), 0, 12);
        return '<article class="reskin-project-card" aria-labelledby="' .
            $anchor .
            '">' .
            '<header class="reskin-project-header">' .
            '<span class="reskin-project-eyebrow">' .
            hsc($this->getLang('project')) .
            '</span>' .
            '<h' .
            $level .
            ' class="reskin-project-title" id="' .
            $anchor .
            '">' .
            hsc($title) .
            '</h' .
            $level .
            '>' .
            '</header>';
    }

    private function renderSection(string $label, int $level): string
    {
        return '<section class="reskin-project-section"><h' .
            $level .
            ' class="reskin-project-section-title">' .
            hsc($label) .
            '</h' .
            $level .
            '>';
    }

    /** Two slots, Info then Results; an empty or non-HTTP(S) slot is left out. */
    private function renderActions(string $value): string
    {
        $links = [];
        foreach (array_pad(explode('|', $value, 2), 2, '') as $index => $url) {
            $url = trim($url);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
                continue;
            }
            $text = $this->getLang($index === 0 ? 'info' : 'results');
            $icon = $index === 0 ? 'bi-box-arrow-up-right' : 'bi-file-earmark-check';
            $links[] =
                '<a class="reskin-project-action" href="' .
                hsc($url) .
                '"><i class="bi ' .
                $icon .
                '" aria-hidden="true"></i><span>' .
                hsc($text) .
                '</span></a>';
        }
        return $links
            ? '<nav class="reskin-project-actions" aria-label="' .
                    hsc($this->getLang('links')) .
                    '">' .
                    implode('', $links) .
                    '</nav>'
            : '';
    }
}
