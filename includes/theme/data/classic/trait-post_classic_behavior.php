<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!trait_exists('OES_Post_Classic_Behavior', false)) {

    /**
     * Class OES_Post_Classic_Behavior
     *
     * Methods of OES_Post that are only needed for classic (non-block) themes.
     *
     * @oesLegacy
     */
    trait OES_Post_Classic_Behavior
    {

        /** @inheritdoc */
        public function prepare_html_main_classic(array $args = []): array
        {
            $title = '';
            if (!$this->has_theme_subtitle) {
                $title = '<div class="oes-sub-subheader-container">' .
                    '<div class="oes-sub-subheader"><h1 class="oes-single-title">' . $this->title . '</h1></div>' .
                    '</div>';
            }

            $contentArray = [
                '010_title' => $title,
                '200_content' => $args['content'] ?? ''
            ];

            return match ($this->type) {
                'single-article' => $this->prepare_html_main_classic_article($args, $contentArray),
                'single-index' => $this->prepare_html_main_classic_index($args, $contentArray),
                'single-contributor' => $this->prepare_html_main_classic_contributor($args, $contentArray),
                default => $this->prepare_html_main_classic_other($args, $contentArray),
            };
        }

        /** @inheritdoc */
        public function get_html_sub_header(array $args = []): string
        {
            return '<div class="oes-sub-subheader-container">' .
                '<div class="oes-sub-subheader">' .
                '<h1 class="oes-single-title">' . $this->get_title() . '</h1>' .
                (method_exists($this, 'get_sub_line') ? $this->get_sub_line() : '') .
                '</div>' .
                '</div>';
        }

        /**
         * Prepare a post of type 'single-article' for the display with a classic theme.
         *
         * @param array $args Additional argument.
         * @param array $contentArray The current content array.
         * @return array Return the modified content array.
         */
        public function prepare_html_main_classic_article(array $args, array $contentArray): array
        {
            $contentArray['091_cover'] = '<div class="oes-cover-info">' .
                oes_get_author_byline_html($args) .
                oes_get_version_info_html([
                    'pub_date' => $args['pub_date'] ?? true,
                    'edit_date' => $args['edit_date'] ?? true]) .
                oes_get_translation_link_html($args) .
                '</div>';

            $contentArray['100_toc'] = (!isset($args['skip-toc']) || !$args['skip-toc']);

            $contentArray['300_notes'] = $this->get_html_notes(array_merge($args, ['position' => 300]));

            $contentArray['350_literature'] = oes_get_literature_html(array_merge($args, ['position' => 350]));

            $contentArray['400_citation'] = oes_get_citation_html(array_merge($args, ['position' => 400]));

            $contentArray['500_metadata'] = $this->get_html_metadata_div(
                $this->get_html_metadata_table_string($args),
                [
                    'position' => 500,
                    'display-header' =>
                        $this->get_classic_metadata_header('single__toc__header_metadata', 'Metadata')
                ]);

            return $contentArray;
        }

        /**
         * Prepare a post of type 'single-index' for the display with a classic theme.
         *
         * @param array $args Additional argument.
         * @param array $contentArray The current content array.
         * @return array Return the modified content array.
         */
        public function prepare_html_main_classic_index(array $args, array $contentArray): array
        {
            $contentArray['500_metadata'] = $this->get_html_metadata_div(
                $this->get_html_metadata_table_string($args),
                ['display-header' => $this->get_classic_metadata_header()]);

            if (!empty($this->part_of_index_pages)) {
                global $oes_language;
                $contentArray['600_index'] = '<div class="oes-index-connections">' .
                    oes_get_index_html([
                        'language' => $oes_language,
                        'display-header' => $this->get_theme_label('single__toc__index')]) .
                    '</div>';
            }

            return $contentArray;
        }

        /**
         * Prepare a post of type 'single-contributor' for the display with a classic theme.
         *
         * @param array $args Additional argument.
         * @param array $contentArray The current content array.
         * @return array Return the modified content array.
         */
        public function prepare_html_main_classic_contributor(array $args, array $contentArray): array
        {
            $contentArray['400_vita'] = oes_get_author_vita_html($args);

            $contentArray['500_metadata'] = $this->get_html_metadata_div(
                $this->get_html_metadata_table_string($args),
                ['display-header' => $this->get_classic_metadata_header()]);

            if (!empty($this->part_of_index_pages)) {
                global $oes, $oes_language;
                if (sizeof($oes->languages) > 1) {

                    /* first current language */
                    $i = 0;
                    $contentArray['600_index_' . $i] = '<div class="oes-index-connections">' .
                        oes_get_index_html([
                            'display-header' => $this->get_theme_label('single__toc__index_contributor'),
                            'language' => $oes_language]) .
                        '</div>';

                    /* then the other */
                    foreach ($oes->languages as $languageKey => $languageData)
                        if ($languageKey !== $oes_language) {
                            $label = $this->get_theme_label('single__toc__index_language_header');
                            $contentArray['600_index_' . ++$i] =
                                '<div class="oes-index-connections">' .
                                (empty($label) ?
                                    '' :
                                    '<div class="oes-index-language-dependent"><h2>' . $label . '</h2></div>') .
                                oes_get_index_html([
                                    'display-header' => $this->get_theme_label('single__toc__index_contributor'),
                                    'language' => $languageKey]) .
                                '</div>';
                        }
                } else
                    $contentArray['600_index'] = '<div class="oes-index-connections">' .
                        oes_get_index_html(
                            ['display-header' => $this->get_theme_label('single__toc__index')]) .
                        '</div>';
            }

            return $contentArray;
        }

        /**
         * Prepare a post of type 'other' or none for the display with a classic theme.
         *
         * @param array $args Additional argument.
         * @param array $contentArray The current content array.
         * @return array Return the modified content array.
         */
        public function prepare_html_main_classic_other(array $args, array $contentArray): array
        {
            $contentArray['500_metadata'] = $this->get_html_metadata_div(
                $this->get_html_metadata_table_string($args),
                ['display-header' =>
                    $this->get_classic_metadata_header('single__toc__header_metadata', 'Metadata')]);

            $contentArray['600_index'] = (!empty($this->part_of_index_pages) ?
                $this->get_index_connections('', '', $args) :
                '');

            return $contentArray;
        }

        /**
         * Get the metadata header for the classic theme.
         *
         * @param string $label The theme label key.
         * @param string $string The header string.
         * @return false|string Return header as string or false.
         */
        public function get_classic_metadata_header(string $label = '', string $string = '')
        {
            if (!empty($label)) {
                return $this->get_theme_label($label, $string);
            }
            elseif (!empty($string)) {
                return $string;
            }
            else return false;
        }

        /**
         * Get the label with version dropdown for the version info (classic themes only).
         *
         * @param array $allVersions All published versions (permalink, version).
         * @param string $label The version field label.
         * @param string $versionFieldKey The version field key.
         * @return string Returns the HTML representation of the version label with dropdown.
         */
        public function get_version_selector_label_classic(array $allVersions, string $label, string $versionFieldKey): string
        {
            /* prepare selection values */
            $selectLabels = '';
            foreach ($allVersions as $version)
                $selectLabels .= sprintf('<li><a href="%s">%s</a></li>',
                    $version['permalink'],
                    $label . ' ' . $version['version']
                );

            return sprintf('<span class="oes-toggle-down oes-versions-toggle">' .
                '<a href="#oes-versions-list" data-toggle="collapse" aria-expanded="false">%s</a>' .
                '<ul id="oes-versions-list" class="collapse">%s</ul></span>',
                $this->get_field_label($versionFieldKey) . ' ' .
                $this->fields[$versionFieldKey]['value-display'],
                $selectLabels
            );
        }
    }
}