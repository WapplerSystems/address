<?php

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'ext-address-type-default' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_address.svg',
    ],
    'ext-address-type-person' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_address_person.svg',
    ],
    'ext-address-type-company' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_address_company.svg',
    ],
    'ext-address-tag' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_tag.svg',
    ],
    'ext-address-contact-type-telephone' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_telephone.svg',
    ],
    'ext-address-contact-type-email' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_email.svg',
    ],
    'ext-address-contact-type-x' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_x.svg',
    ],
    'ext-address-contact-type-mobilephone' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_mobilephone.svg',
    ],
    'ext-address-contact-type-website' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_website.svg',
    ],
    'ext-address-contact-type-fax' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_fax.svg',
    ],
    'ext-address-contact-type-threema' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_unknown.svg',
    ],
    'ext-address-contact-type-linkedin' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_linkedin.svg',
    ],
    'ext-address-contact-type-instagram' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_instagram.svg',
    ],
    'ext-address-contact-type-vimeo' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_vimeo.svg',
    ],
    'ext-address-contact-type-twitch' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_twitch.svg',
    ],
    'ext-address-contact-type-xing' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_xing.svg',
    ],
    'ext-address-contact-type-facebook' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_facebook.svg',
    ],
    'ext-address-contact-type-blog' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_blog.svg',
    ],
    'ext-address-contact-type-mastodon' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_mastodon.svg',
    ],
    'ext-address-contact-type-youtube' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_youtube.svg',
    ],
    // Table icon for tx_address_domain_model_contact (permission lists, record
    // list headers) and fallback for contact types without an icon of their own.
    'ext-address-contact-type-default' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_content_unknown.svg',
    ],
    'ext-address-link' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/address_domain_model_link.svg',
    ],
    'ext-address-plugin-list-and-detail' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-list-and-detail.svg',
    ],
    'ext-address-plugin-list' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-list.svg',
    ],
    'ext-address-plugin-detail' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-detail.svg',
    ],
    'ext-address-plugin-category-list' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/Extension.svg',
    ],
    'ext-address-plugin-search-form' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-search-form.svg',
    ],
    'ext-address-plugin-search-result' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-search-result.svg',
    ],
    'ext-address-plugin-tag-list' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/Extension.svg',
    ],
    'ext-address-plugin-map' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:address/Resources/Public/Icons/plugin-map.svg',
    ],
];
