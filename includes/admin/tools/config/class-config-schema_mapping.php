<?php

/**
 * @file
 * @reviewed 3.0.0
 */

namespace OES\Admin\Tools;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists(__NAMESPACE__ . '\Config', false)) oes_include('admin/tools/config/class-config.php');
if (!class_exists(__NAMESPACE__ . '\Schema', false)) oes_include('admin/tools/config/class-config-schema.php');

if (!class_exists(__NAMESPACE__ . '\Schema_Mapping', false)) {

    /**
     * Class Schema_Mapping
     *
     * Implements the config tool for admin configurations.
     */
    class Schema_Mapping extends Schema
    {

        /** @inheritdoc */
        public function set_table_data_for_display(): void
        {
            match ($this->component) {
                'post_types' => $this->set_post_type(),
                'taxonomies' => $this->set_taxonomy(),
                default => null,
            };
        }

        /**
         * Set options for post type.
         * @return void
         */
        protected function set_post_type(): void
        {
            $postTypeData = oes_get_post_type($this->object);
            $keyPrefix = "post_types[{$this->object}][oes_args]";

            $schemaType = $postTypeData['schema'] ?? null;

            $this->set_schema_type($keyPrefix, $schemaType);

            $selects = oes_get_object_select_options($this->object);
            $titleOptions = $selects['title'] ?? [];
            $options = $selects['all'] ?? [];
            $fieldOptions = array_merge($selects['fields'] ?? [], $selects['parent'] ?? []);

            $paramGroup = \OES\Model\get_schema_config($this->schema_type);
            $groupLabels = \OES\Model\get_schema_config_groups();

            foreach($paramGroup as $group => $params){

                $this->add_table_header($groupLabels[$group] ?? $group, 'tag');

                foreach($params as $paramKey => $param){

                    if(is_array($param['schema_types'] ?? null) && !in_array($schemaType, $param['schema_types'])) {
                        continue;
                    }

                    if($paramKey == 'title'){
                        $this->render_select_row(
                            __('Title', 'oes'),
                            $keyPrefix . '[display_titles][title_display]',
                            $postTypeData['display_titles']['title_display'] ?? 'wp-title',
                            $titleOptions);
                    }
                    else {
                        $this->render_schema_param($paramKey, $param, $postTypeData, $keyPrefix, $selects, $fieldOptions, $options);
                    }
                }
            }
        }

        protected function set_schema_type(string $keyPrefix, string $schemaType): void
        {
            $this->add_table_row(
                [
                    'title' => __('Format', 'oes'),
                    'key' => $keyPrefix . '[schema]',
                    'value' => $schemaType ?: 'Thing',
                    'type' => 'select',
                    'args' => ['options' => \OES\Model\get_schema_org_types()]
                ]
            );
        }

        /**
         * Set options for taxonomy.
         * @return void
         */
        protected function set_taxonomy(): void
        {
            $taxonomyData = oes_get_taxonomy($this->object);
            $keyPrefix = "taxonomies[{$this->object}][oes_args]";

            $selects = oes_get_object_select_options($this->object, false, ['title' => true]);
            $titleOptions = $selects['title'] ?? [];

            $redirectOptions = ['none' => '-'];
            foreach (oes_get_post_types() as $key => $data) {
                $redirectOptions[$key] = $data['label'] ?? $key;
            }

            $this->render_select_row(
                __('Redirect', 'oes'),
                $keyPrefix . '[redirect]',
                $taxonomyData['redirect'] ?? 'none',
                $redirectOptions);

            if (!empty($titleOptions)) {
                $this->render_select_row(
                    __('Title for single display', 'oes'),
                    $keyPrefix . '[display_titles][title_display]',
                    $taxonomyData['display_titles']['title_display'] ?? 'wp-title',
                    $titleOptions);
            }
        }

        /**
         * Render a schema row.
         * @param string $paramKey
         * @param array $param
         * @param array $data
         * @param string $keyPrefix
         * @param array $selects
         * @param array $fieldOptions
         * @param array $allOptions
         * @return void
         */
        protected function render_schema_param(string $paramKey, array $param, array $data, string $keyPrefix, array $selects, array $fieldOptions, array $allOptions): void
        {
            $isMultiple = $param['multiple'] ?? false;
            $hasPattern = $param['pattern'] ?? false;

            $value = $isMultiple ? ($data[$paramKey] ?? []) : ($data[$paramKey] ?? '');

            $inputOptions = match ($param['options'] ?? null) {
                'options' => $allOptions,
                'taxonomies' => array_merge($selects['taxonomies'] ?? [], $selects['parent-taxonomies'] ?? []),
                default => $isMultiple ? $fieldOptions : array_merge(['none' => '-'], $fieldOptions),
            };

            $args = ['options' => $inputOptions];
            if ($isMultiple) {
                $args += [
                    'multiple' => true,
                    'reorder' => true,
                    'hidden' => true,
                ];
            }

            $optionName = isset($param['option_name'])
                ? "oes_option[{$param['option_name']}]"
                : ($keyPrefix . '[' . $paramKey . ']');

            if (isset($param['option_name'])) {
                $value = get_option($param['option_name']);
            }

            if ($hasPattern) {
                $jsonValue = is_array($value) ? $value : [];

                $triggerTextArray = $jsonValue['pattern'] ?? [];
                if(!is_array($triggerTextArray)) {
                    $triggerTextArray = [];
                }

                $triggerText = $this->get_pattern_text($triggerTextArray, $allOptions);
                $patternID = str_replace(['[', ']'], ['-', ''], "$keyPrefix-$paramKey");
                $patternButton = $this->get_pattern_button($patternID, $triggerText);
                $patternValue = isset($jsonValue['pattern']) ? esc_attr(wp_json_encode($jsonValue['pattern'])) : '';

                $this->add_table_row(
                    [
                        'title' => $param['label'] ?? $optionName,
                        'key' => $keyPrefix . '[' . $paramKey . '][field]',
                        'value' => $jsonValue['field'] ?? 'none',
                        'type' => 'select',
                        'args' => $args,
                    ],
                    ['additional' => $patternButton],
                    [
                        'title' => ($param['label'] ?? $optionName) . ' (Pattern)',
                        'key' => $keyPrefix . '[' . $paramKey . '][pattern]',
                        'value' => $patternValue,
                        'type' => 'text',
                        'args' => ['class' => 'oes-display-none']
                    ]
                );
            } else {

                $stringValue = $data[$paramKey . '_string'] ?? '';

                $this->render_select_row($param['label'] ?? $optionName, $optionName, $value, $inputOptions, $isMultiple);// TODO oesDevelopment , true, $stringValue);
            }
        }

        /**
         * Get pattern text.
         * @param array $patternParts
         * @param array $options
         * @return string
         */
        protected function get_pattern_text(array $patternParts, array $options): string
        {
            $text = '';
            foreach ($patternParts as $part) {
                $text .= $part['prefix'] . ($part['string_value'] ?? '');
                if (($part['field_key'] ?? '') !== 'none') {
                    $text .= '[' . ($options[$part['field_key']] ?? $part['field_key']) . ']';
                }
                $text .= $part['suffix'] ?? '';
            }
            return $text ?: __('Use Pattern instead', 'oes');
        }

        /**
         * Get pattern button.
         * @param string $id
         * @param string $text
         * @return string
         */
        protected function get_pattern_button(string $id, string $text): string
        {
            return sprintf(
                '<div class="oes-config-subline"><a href="javascript:void(0);" id="%s" onclick="oesPattern.InitPanel(\'%s\')">%s</a></div>',
                esc_attr($id),
                esc_attr($id),
                esc_html($text)
            );
        }
    }

    oes_add_tool(__NAMESPACE__ . '\Schema_Mapping', 'schema-mapping');
}
