<?php

return [
    # Middleware for the label / parcel index / remove routes. Labels carry recipient
    # addresses – keep at least 'auth'; apps with customer accounts should restrict to admins.
    'route_middleware' => ['web', 'auth'],

    'PACKETA_API_PASSWORD' => env('PACKETA_API_PASSWORD'),
    'PACKETA_LABEL_FORMAT' => 'A6 on A6',

    'GLS_USERNAME'     => env('GLS_USERNAME'),
    'GLS_PASSWORD'     => env('GLS_PASSWORD'),
    'GLS_PHONE'        => env('PHONE'),
    'GLS_HOUSE_NUMBER' => env('HOUSE_NUMBER'),
    'GLS_STREET'       => env('STREET'),
    'GLS_SENDER_INFO'  => env('SENDER_INFO'),

    'GLS_CLIENTS' => [
        'eshop.cz' => [
            'id'          => '123456',
            'email'       => 'info@eshop.cz',
            'contactName' => 'info@eshop.cz',
            'name'        => 'Eshop name',
        ],
    ],

    # Client number for COD parcels to a country, for example 'PL' => '123456'. Other parcels use GLS_CLIENTS.
    'GLS_COD_CLIENT_IDS' => [],

    'BALIKOVNA_BASE_URL'        => 'https://b2b-test.postaonline.cz:444/restservices/ZSKService/v1/',
    'BALIKOVNA_API_TOKEN'       => env('BALIKOVNA_API_TOKEN'),
    'BALIKOVNA_SECRET_KEY'      => env('BALIKOVNA_SECRET_KEY'),
    'BALIKOVNA_FORM_ID'         => 103,
    'BALIKOVNA_CUSTOMER_ID'     => env('BALIKOVNA_CUSTOMER_ID'),
    'BALIKOVNA_LOCATION_NUMBER' => env('BALIKOVNA_LOCATION_NUMBER', 4),
    'BALIKOVNA_POST_CODE'       => env('BALIKOVNA_POST_CODE'),
    'BALIKOVNA_ID_CCK'          => env('BALIKOVNA_ID_CCK'),

    'DPD_USE_TEST_ENV'     => env('DPD_USE_TEST_ENV', false),
    'DPD_GEOAPI_BASE'      => env('DPD_GEOAPI_BASE', 'https://geoapi.dpd.cz/v1'),
    'DPD_GEOAPI_BASE_TEST' => env('DPD_GEOAPI_BASE_TEST', 'https://geoapi-test.dpd.cz/v1'),
    'DPD_LABEL_PAGE_SIZE'  => env('DPD_LABEL_PAGE_SIZE', 'A6'),
    'DPD_LABELS_PER_PAGE'  => env('DPD_LABELS_PER_PAGE', 1),
    'DPD_NOTIFICATION'     => env('DPD_NOTIFICATION', false),

    # Cost estimate in Dpd::getCostFor(). DPD changes the fuel surcharge every week (about 20 % in Nov 2026).
    # The COD cost is an estimate (same as GLS abroad) until DPD confirms its fee.
    'DPD_FUEL_SURCHARGE'    => 0.20,
    'DPD_TOLL_SURCHARGE'    => 1.10,
    'DPD_COD_COSTS'         => 24,
    'DPD_WEIGHT_MULTIPLIER' => 1.6,

    # DPD ČR price list 2026 in CZK without VAT ("Gramodesky IC 2026"). Keys are the kg limits of the bands.
    # Dpd::getCostFor() uses the DE row for a country without a row.
    'DPD_PRICE_LIST' => [
        'CZ' => [
            'private' => [3 => 58, 5 => 64, 10 => 69, 20 => 91, 99 => 118],
            'pickup'  => [3 => 45, 10 => 55, 99 => 80],
        ],
        'SK' => [
            'private' => [3 => 88, 5 => 102, 10 => 118, 20 => 148, 99 => 169],
            'pickup'  => [3 => 78, 5 => 92, 10 => 109, 99 => 148],
        ],
        'PL' => [
            'private' => [3 => 88, 5 => 102, 10 => 118, 20 => 148, 99 => 169],
            'pickup'  => [3 => 78, 5 => 92, 10 => 109, 99 => 148],
        ],
        'DE' => [
            'private' => [3 => 125, 5 => 145, 10 => 169, 20 => 175, 99 => 245],
            'pickup'  => [3 => 99, 5 => 119, 10 => 149, 99 => 175],
        ],
        'FR' => [
            'private' => [3 => 199, 5 => 255, 10 => 315, 20 => 345, 99 => 525],
            'pickup'  => [3 => 149, 5 => 199, 10 => 265, 99 => 345],
        ],
        'NL' => [
            'private' => [3 => 165, 5 => 189, 10 => 219, 20 => 245, 99 => 305],
            'pickup'  => [3 => 135, 5 => 155, 10 => 185, 99 => 245],
        ],
    ],

    'DPD_ACCOUNTS' => [],

    # Cost estimate in Gls::getCostFor(). Source: GLS invoice 26077744 (Nov 2026, client 50016236), CZK without VAT.
    # Keys are the kg limits of the bands. Bands without invoice rows are the old price list scaled to the new prices.
    'GLS_PRICE_LIST' => [
        0 => [5 => 63, 10 => 63, 20 => 68, 99 => 70],      # CZ courier
        1 => [5 => 85, 10 => 125, 20 => 159, 99 => 207],   # SK, PL
        2 => [5 => 98, 10 => 151, 20 => 191, 99 => 255],   # DE, AT, HU
        3 => [5 => 114, 10 => 170, 20 => 231, 99 => 310],  # NL, LU, BE, DK, HR
        4 => [5 => 119, 10 => 243, 20 => 313, 99 => 475],  # EE, LT, LV, RO, SI
        5 => [5 => 159, 10 => 254, 20 => 368, 99 => 504],  # FR, BG, IT, SE
        6 => [5 => 162, 10 => 366, 20 => 480, 99 => 646],  # ES, PT
        7 => [5 => 220, 10 => 405, 20 => 575, 99 => 708],  # FI, GB, IE, CH, NO, LI
        8 => [5 => 236, 10 => 434, 20 => 617, 99 => 760],  # GR and other countries
    ],

    # GLS changes the fuel surcharge every month (18 % in Nov 2026). The toll is for each started kg.
    'GLS_DIESEL_SURCHARGE'        => 0.18,
    'GLS_TOLL_SURCHARGE_DOMESTIC' => 0.94,
    'GLS_TOLL_SURCHARGE_FOREIGN'  => 1.47,
    'GLS_COD_COSTS_DOMESTIC'      => 20,
    'GLS_COD_COSTS_FOREIGN'       => 20,
    'GLS_PARCELSHOP_DISCOUNT'     => 27,
    # GLS measures the parcel. Its weight is about the same as Order::weight.
    'GLS_WEIGHT_MULTIPLIER' => 1.0,
    # Card fee is 1.3 % (CZ) or 1.1 % (abroad) of the COD amount. About one third of COD customers pay by card.
    'GLS_COD_CARD_PAYMENT' => 0.004,
    # CZ ParcelShop goes on the client 53009014. Its invoice is not in the mailbox: the values come from the GLS e-mail of 21 Sep 2026.
    'GLS_PARCELSHOP_CZ_PRICE'     => 42,
    'GLS_PARCELSHOP_CZ_COD_COSTS' => 4,

    # Cost estimate in Packeta::getCostFor(). Source: Packeta invoices 6010764732 and 6010781261 (16.–29. 11. 2026), CZK without VAT.
    # Keys: country, then Packeta carrier id (CarrierId), then the kg limit of the band. The key 'default' is the Packeta network (no carrier id).
    # The weight is Packeta::declaredWeight() (Order::weight, max. 15 kg), the same weight that createPacket sends.
    'PACKETA_PRICE_LIST' => [
        'CZ' => [
            'default' => [5 => 42, 10 => 62],
            106  => [10 => 72],  # CZ_PACKETA_HD
        ],
        'SK' => [
            'default' => [5 => 62, 10 => 72],
            131  => [10 => 72],  # SK_PACKETA_HD
        ],
        'HU' => [
            'default'  => [10 => 49.53],
            32970 => [10 => 49.53],   # HU_FOXPOST_BOX
            4539  => [10 => 95.48],   # HU_HUNGARIAN_POST_PP
            29760 => [10 => 90.69],   # HU_HUNGARIAN_POST_BOX
            763   => [10 => 107.63],  # HU_HUNGARIAN_POST_HD
        ],
        'PL' => [
            'default'  => [10 => 84.85],
            3060  => [10 => 84.85],  # PL_INPOST
            14052 => [10 => 82.62],  # PL_POCZTA_POLSKA
            4162  => [2 => 119.74, 10 => 124.36],  # PL_PACKETA_HD
        ],
        'DE' => [
            'default' => [1 => 121.29, 2 => 126.84, 5 => 139.8, 10 => 154.88],
            6373 => [1 => 121.29, 2 => 126.84, 5 => 139.8, 10 => 154.88],  # DE_HERMES_HD
            6828 => [5 => 111.24, 10 => 140.32],                                          # DE_HERMES_PP
            39103 => [1 => 180, 2 => 190, 5 => 200, 10 => 230],                        # DE DHL HD
        ],
        'AT' => ['default' => [10 => 220]],
        'NL' => ['default' => [2 => 250, 5 => 260, 10 => 295]],
        'BE' => ['default' => [10 => 265]],
        'FR' => [
            'default' => [1 => 240, 10 => 270],
            # Colissimo HD. String keys keep the decimal kg limits.
            4309 => ['0.25' => 200, '0.5' => 220, '0.75' => 230, '1' => 250, '2' => 300, '5' => 350, '10' => 470, '15' => 570],
        ],
        'IT' => ['default' => [1 => 175, 2 => 199, 5 => 255, 10 => 320]],
        'ES' => ['default' => [1 => 170, 10 => 180]],
        'GR' => ['default' => [10 => 130]],
        'RO' => ['default' => [10 => 100]],
        'LT' => ['default' => [10 => 150.83]],
        'SI' => ['default' => [10 => 110]],
    ],
    'PACKETA_DEFAULT_PRICE_LIST' => [10 => 250],
    # Only the Packeta network (CZ, SK, HU) has the fuel surcharge and the toll. The toll is for each started kg.
    # Packeta changes the fuel surcharge every month (19.5 % in Nov 2026, 19 % in the price list of 5 Dec 2026).
    'PACKETA_NETWORK_COUNTRIES' => ['CZ', 'SK', 'HU'],
    'PACKETA_NETWORK_CARRIERS'  => [106, 131, 32970],
    'PACKETA_FUEL_SURCHARGE'   => 0.19,
    'PACKETA_TOLL_SURCHARGE'   => 1.10,
    # COD fee: carrier id first, then country, then default.
    'PACKETA_COD_COSTS' => [
        4162      => 35,
        4539      => 30,
        29760     => 30,
        763       => 30,
        'HU'      => 21,
        'default' => 15,
    ],
    # Card fee is 1.4 % of the COD amount. About 60 % of COD customers pay by card.
    'PACKETA_COD_CARD_PAYMENT' => 0.009,
    # Fixed fee for each parcel: InPost insurance 15 Kč (value up to 3000 PLN), Hermes fee 8 Kč.
    'PACKETA_FIXED_SURCHARGES' => [
        3060 => 15,
        6373 => 8,
        6828 => 8,
        'DE' => 8,
    ],
    # Insurance by the order value in CZK (Packeta price list tiers 25 / 100 / 200 / 400 / 700 EUR).
    'PACKETA_VALUE_INSURANCE' => [
        6373 => [610 => 0, 2440 => 35, 4880 => 45, 9760 => 105, 99999 => 180],
        6828 => [610 => 0, 2440 => 40, 4880 => 60, 9760 => 115, 99999 => 190],
        'DE' => [610 => 0, 2440 => 35, 4880 => 45, 9760 => 105, 99999 => 180],
        39103 => [2440 => 0, 4880 => 60, 9760 => 115, 99999 => 190],   # DHL HD
        8001  => [2440 => 0, 4880 => 75, 9760 => 150, 99999 => 250],   # NL_DHL_PP
    ],

    'CUT_OFF_TIMES' => [
        'GENERAL'     => '12:00',
        'GLS'         => '12:00',
        'Zásilkovna'  => '12:00',
        'Balíkovna'   => '12:00',
        'Allegro One' => '12:00',
        ''            => '15:00',
    ],

    # Send email when parcel status changes to "Na cestě zpátky"
    # Requires the parcelable model to have hasEvents(), createEvent(), and mailSelf() methods
    # and ReturnController::EVENT_PARCEL_RETURNING_EMAIL_SENT constant
    'send_returning_email' => false,
];
