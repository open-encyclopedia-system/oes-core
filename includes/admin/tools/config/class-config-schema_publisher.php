<?php

namespace OES\Admin\Tools;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists(__NAMESPACE__ . '\Config', false)) oes_include('admin/tools/config/class-config.php');
if (!class_exists(__NAMESPACE__ . '\Schema', false)) oes_include('admin/tools/config/class-config-schema.php');
if (!class_exists(__NAMESPACE__ . '\Schema_OES', false)) oes_include('admin/tools/config/class-config-schema_oes.php');

if (!class_exists(__NAMESPACE__ . '\Schema_Publisher', false)) {

    /**
     * Class Schema_Publisher
     *
     * Implement the config tool for admin configurations.
     */
    class Schema_Publisher extends Schema_OES
    {

        /** @inheritdoc */
        function set_table_data_for_display(): void
        {
            $value = oes_get_publisher();

            $configs['publisher_type'] = [
                'option_key' => ['oes_publisher', 'type'],
                'label' => __('Format', 'oes'),
                'type' => 'select',
                'options' => ['options' => \OES\Model\get_schema_org_types()],
                'value' => $value['type'] ?? 'Organization'
            ];

            $configs['publisher_name'] = [
                'option_key' => ['oes_publisher', 'name'],
                'label' => __('Name', 'oes'),
                'type' => 'text',
                'value' => $value['name'] ?? '',
            ];

            $configs['publisher_url'] = [
                'option_key' => ['oes_publisher', 'url'],
                'label' => __('URL', 'oes'),
                'type' => 'text',
                'value' => $value['url'] ?? '',
            ];

            $configs['publisher_description'] = [
                'option_key' => ['oes_publisher', 'description'],
                'label' => __('Description', 'oes'),
                'type' => 'text',
                'value' => $value['description'] ?? '',
            ];

            $this->add_config_rows($configs);
        }
    }

    oes_add_tool(__NAMESPACE__ . '\Schema_Publisher', 'schema-publisher');
}
