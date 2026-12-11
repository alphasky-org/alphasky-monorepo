<?php

return [
    'name' => 'core/setting::setting.email.base_template',
    'description' => 'core/setting::setting.email.base_template_description',
    'templates' => [
        'test' => [
            'title' => 'core/setting::setting.delivery_check_title',
            'description' => 'core/setting::setting.delivery_check_description',
            'subject' => 'core/setting::setting.delivery_check_subject',
            'can_off' => false,
        ],
        'header' => [
            'title' => 'core/setting::setting.email.template_header',
            'description' => 'core/setting::setting.email.template_header_description',
        ],
        'footer' => [
            'title' => 'core/setting::setting.email.template_footer',
            'description' => 'core/setting::setting.email.template_footer_description',
        ],
    ],
];
