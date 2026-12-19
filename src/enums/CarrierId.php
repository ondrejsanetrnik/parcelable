<?php

namespace Ondrejsanetrnik\Parcelable\enums;

/**
 * https://pickup-point.api.packeta.com/v5/d3b8401799d472fd/carrier/json?lang=cs
 * Order::whereIn('delivery', ['Zásilkovna', 'Zásilkovna na adresu'])->pluck('carrier_id')->filter()->countBy()->sortDesc()->mapWithKeys(fn($count, $id) => [Ondrejsanetrnik\Parcelable\enums\CarrierId::tryFrom($id)?->name ?? $id => $count])
 */
enum CarrierId: int
{
    case AT_AUSTRIAN_POST_HD = 80;
    case CZ_PACKETA_HD = 106;
    case SK_PACKETA_HD = 131;
    case PL_INPOST = 3060;
    case PL_PACKETA_HD = 4162;
    case PL_POCZTA_POLSKA = 14052;
    case HU_FOXPOST_BOX = 32970;
    case DE_HERMES_PP = 6828;
    case DE_HERMES_HD = 6373;
    case DE_DHL_HD = 39103;
    case NL_DHL_PP = 8001;
    case HU_HUNGARIAN_POST_PP = 4539;
    case HU_HUNGARIAN_POST_HD = 763;
    case HU_HUNGARIAN_POST_BOX = 29760;
    case ES_MRW_PP = 4654;
    case LV_OMNIVA_BOX = 5064;
    case GR_BOXNOW_BOX = 20409;
    case RO_SAMEDAY_BOX = 7455;
    case LT_OMNIVA_BOX = 5066;
    case BE_BELGIAN_POST_PP = 7910;
    case FR_COLLISIMO_PP = 4307;
    case LT_LITHUANIAN_POST_BOX = 18809;
    case EE_OMNIVA_BOX = 5062;
    case SE_POST_NORD_PP = 4826;
    case BG_BOXNOW_BOX = 33777;
    case RO_FAN_BOX = 32428;
    case SI_POST_BOX = 19517;
    case BG_SPEEDY_PP = 4017;
    case IT_ITALIAN_POST_PUNTO_POSTE_PP = 32528;
    case IT_ITALIAN_POST_PP = 29660;
    case IT_BARTOLINI_PP = 9104;
    case LT_VENIPAK_BOX = 25992;
    case FI_POST_NORD_PP = 4828;
    case BG_ECONT_PP = 19471;
    case PT_MRW_PP = 4656;
    case GR_ELTA_COURIER_PP = 27955;
    case SI_POST_PP = 19516;
    case FI_MATKAHUOLTO_BOX = 26987;

    public static function getAllowedIdsForDirectLabelPrinting(): array
    {
        return [
            self::PL_INPOST->value,
            self::PL_POCZTA_POLSKA->value,
            self::HU_FOXPOST_BOX->value,
            self::HU_HUNGARIAN_POST_HD->value,
            self::HU_HUNGARIAN_POST_PP->value,
            self::HU_HUNGARIAN_POST_BOX->value,
            self::DE_HERMES_PP->value,
            self::DE_HERMES_HD->value,
            self::DE_DHL_HD->value,
            self::NL_DHL_PP->value,
            self::ES_MRW_PP->value,

            # Packeta::isBarcode() does not know GR_BOXNOW_BOX (10 digits only) and BG_SPEEDY_PP (28 digits, the same as DPD).
            self::LV_OMNIVA_BOX->value,
            self::LT_OMNIVA_BOX->value,
            self::RO_SAMEDAY_BOX->value,
            self::LT_LITHUANIAN_POST_BOX->value,
            self::BE_BELGIAN_POST_PP->value,
            self::GR_BOXNOW_BOX->value,
            self::IT_ITALIAN_POST_PUNTO_POSTE_PP->value,
            self::FR_COLLISIMO_PP->value,
            self::RO_FAN_BOX->value,
            self::BG_SPEEDY_PP->value,
            self::AT_AUSTRIAN_POST_HD->value,
        ];
    }
}
