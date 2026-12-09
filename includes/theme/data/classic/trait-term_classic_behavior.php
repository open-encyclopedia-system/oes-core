<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!trait_exists('OES_Term_Classic_Behavior', false)) {

    /**
     * Class OES_Term_Classic_Behavior
     *
     * Methods of OES_Term that are only needed for classic (non-block) themes.
     *
     * @oesLegacy
     */
    trait OES_Term_Classic_Behavior
    {
        /** @inheritdoc */
        public function prepare_html_main_classic(array $args = []): array
        {
            $contentArray = [];

            if (!$this->has_theme_subtitle) {
                $contentArray['010_title'] = '<div class="oes-sub-subheader-container">' .
                    '<div class="oes-sub-subheader">' .
                    '<h1 class="oes-single-title">' . $this->title . '</h1>' .
                    '</div>' .
                    '</div>';
            }

            global $oes_language;
            if(!empty($this->part_of_index_pages)) {
                $contentArray['400_index'] = '<div class="oes-index-connections">' .
                    oes_get_index_html([
                        'language' => $oes_language,
                        'display-header' => $this->get_theme_label('single__toc__index')]) .
                    '</div>';
            }

            if ($oes_language === 'language0') {
                $description = get_term($this->object_ID)->description;
                if (!empty($description)) {
                    $contentArray['100_description'] = '<div class="oes-term-single-description">' .
                        $description .
                        '</div>';
                }
            } else {
                $metadata = get_term_meta($this->object_ID);
                if (isset($metadata['description_' . $oes_language][0]) &&
                    !empty($metadata['description_' . $oes_language][0])) {
                    $contentArray['100_description'] = '<div class="oes-term-single-description">' .
                        $metadata['description_' . $oes_language][0] .
                        '</div>';
                }
            }

            return $contentArray;
        }
    }
}