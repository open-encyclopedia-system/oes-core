<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!trait_exists('OES_Object_Classic_Behavior', false)) {

    /**
     * Trait OES_Object_Classic_Behavior
     *
     * Methods of OES_Object that are only needed for classic (non-block) themes.
     *
     * @oesLegacy
     */
    trait OES_Object_Classic_Behavior
    {
        /**
         * Prepare HTML content of post for a classic theme.
         *
         * @param array $args Custom parameters.
         * @return array Returns the post content as array.
         */
        public function prepare_html_main_classic(array $args = []): array
        {
            return [
                '100_toc' => (!isset($args['skip-toc']) || !$args['skip-toc']),
                '200_content' => $args['content'] ?? ''
            ];
        }

        /**
         * Add a header to the table of contents (classic themes only).
         *
         * Removes the content of <oesnote> tags from the label, then stores the entry.
         *
         * @param string $headerText The header text.
         * @param string $id The anchor id.
         * @param int $level The header level.
         * @param array $args Additional parameters, see generate_table_of_contents_header().
         * @return void
         */
        public function add_header_to_table_of_contents(string $headerText, string $id, int $level, array $args = []): void
        {
            $cleanTextForToC = '';

            $splitForNotes = explode('<oesnote>', $headerText);
            if ($splitForNotes && sizeof($splitForNotes) > 1) {
                foreach ($splitForNotes as $splitPart) {
                    if ($notePosition = strpos($splitPart, '</oesnote>')) {
                        $cleanTextForToC .= substr($splitPart, $notePosition + 10);
                    } else {
                        $cleanTextForToC .= $splitPart;
                    }
                }
            }

            $cleanTextForToC = strip_tags($cleanTextForToC, '');

            $this->table_of_contents[] = [
                'anchor' => $id,
                'label' => empty($cleanTextForToC) ? $headerText : $cleanTextForToC,
                'level' => $level,
                'position' => $args['position'] ?? 2,
                'consecutive' => sizeof($this->table_of_contents) + 1,
                'block-heading' => $args['block-heading'] ?? false
            ];
        }

        /**
         * Replace header text HTML tags <h1>, ..., <h6> in string with this class's header text while adding header to
         * table of contents.
         *
         * @return void
         */
        public function generate_headers_for_toc_in_content(): void
        {
            $objectID = $this->object_ID;

            if (!has_block('heading', $objectID)) {
                return;
            }

            $blocks = parse_blocks(get_post($objectID)->post_content);
            if (!$blocks) {
                return;
            }

            foreach ($blocks as $singleBlock) {

                if ($singleBlock['blockName'] != 'core/heading') {
                    continue;
                }

                $headingText = oes_get_text_from_html_heading($singleBlock['innerHTML']);

                if (!$headingText) {
                    continue;
                }

                $level = $singleBlock['attrs']['level'] ?? 2;
                $id = oes_replace_string_for_anchor(strip_tags($headingText ?? ''));

                $this->generate_table_of_contents_header(
                    $headingText,
                    $level,
                    ['position' => 1, 'id' => $id, 'block-heading' => true]
                );
            }
        }

        /**
         * Get the HTML representation of the sub header.
         *
         * @param array $args Additional arguments.
         * @return string Return the HTML representation of the sub header.
         */
        public function get_html_sub_header(array $args = []): string
        {
            return '';
        }

        /**
         * Prepare the table of contents for main display.
         *
         * @return string Return the html representation of the table of contents.
         */
        public function prepare_html_table_of_contents(): string
        {
            $includeToc = oes_get_field('field_oes_page_include_toc', $this->object_ID);

            if (is_null($includeToc)) {
                $includeToc = (!isset($args['skip-toc']) || !$args['skip-toc']);
            }

            if (!$includeToc) {
                return '';
            }

            $this->generate_headers_for_toc_in_content();
            return $this->get_html_table_of_contents();
        }

        /**
         * Get the HTML representation of the table of contents.
         *
         * @param array $args An array containing parameters for the table of contents. Valid parameters are:
         *  'toc-header-exclude'    : If false the header above the table of contents will be excluded.
         *  'toc-header'            : The table of contents header. Default is 'Table of Contents'.
         *
         * @return string Return the table of contents as string.
         */
        public function get_html_table_of_contents(array $args = []): string
        {
            $tableOfContent = $this->table_of_contents;
            if (empty($tableOfContent)) {
                return '';
            }

            $columnPosition = array_column($tableOfContent, 'position');
            $columnConsecutive = array_column($tableOfContent, 'consecutive');
            if ($columnPosition && $columnConsecutive) {
                array_multisort($columnPosition, $columnConsecutive, SORT_ASC, $tableOfContent);
            }

            $headings = [];
            foreach ($tableOfContent as $header) {
                $headings[] = sprintf('<li class="oes-toc-header%s">%s</li>',
                    $header['level'],
                    oes_get_html_anchor(
                        $header['label'],
                        '#' . $header['anchor'],
                        'oes_toc_' . $header['anchor'],
                        ('oes-toc-anchor' .
                             (!empty($header['block-heading'] ?? '') ? ' oes-toc-block-heading' : ''))
                    )
                );
            }

            if(empty($headings)) {
                return '';
            }

            $tocHTML = '<div class="oes-table-of-contents-wrapper">';

            if (!($args['toc-header-exclude'] ?? false)) {
                $tocHTML .= '<h2 class="oes-content-table-header" id="oes-toc-header">' .
                    ($args['toc-header'] ??
                        $this->get_theme_label('single__toc__header_toc', 'Table of Contents')) .
                    '</h2>';
            }

            $tocHTML .= '<ul class="oes-table-of-contents oes-vertical-list">' .
                implode('', $headings) . '</ul>';
            $tocHTML .= '</div>';

            return $tocHTML;
        }

        private function get_index_connection_entry_html_classic(array $row, array $args): string
        {
            return sprintf('<div class="oes-index-connection oes-post-filter-wrapper oes-post-%s">' .
                '<a href="#row%s" data-toggle="collapse" aria-expanded="false" ' .
                'class="oes-archive-plus oes-toggle-down-before"></a>' .
                '%s<div class="oes-archive-table-wrapper collapse" id="row%s">' .
                '<table class="oes-archive-table oes-simple-table">%s</table>' .
                '</div>' .
                '</div>',
                oes_get_post_language($row['id']) ?: 'all',
                $row['id'],
                $this->get_index_entry_title($row),
                $row['id'],
                $this->get_index_entry_preview($row)
            );
        }

        /**
         * Get the HTML representation of the connected index posts for list representation.
         * @oesLegacy : class are updated, and use details block instead of toggle.
         *
         * @param array $posts The connected index posts.
         * @return string Returns an HTML representation of the connected index posts.
         */
        public function get_index_connection_html_list_classic_theme(array $posts): string
        {
            return $this->get_index_connection_html_list($posts);
        }

    }
}
