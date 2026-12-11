<?php

namespace Ondrejsanetrnik\Parcelable;

use App\Models\Entity;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Ondrejsanetrnik\Core\CoreResponse;
use Ondrejsanetrnik\Parcelable\enums\CarrierId;
use SoapClient;
use SoapFault;

/**
 * @method static packetStatus(int $parcelNumber)
 * @method static packetTracking(int $parcelNumber)
 * @method static createPacketClaimWithPassword(array $array)
 * @method static packetLabelPdf($id, string $string, int $int)
 * @method static createPacket(array $array)
 * @method static packetAttributesValid(array $array)
 * @method static packetCourierNumberV2(int $id)
 * @method static packetCourierLabelPdf(int $id, $externalCarrierId)
 */
class Packeta
{
    public const STATUS_MAP = [
        'received data'                   => 'Čeká na vyzvednutí kurýrem',
        'arrived'                         => 'Přijata k přepravě',
        'reverse packet arrived'          => 'Přijata k přepravě',
        'collected'                       => 'Přijata k přepravě',
        'prepared for departure'          => 'V přepravě',
        'departed'                        => 'V přepravě',
        'no favourite point set redirect' => 'V přepravě',
        'favourite point redirect'        => 'V přepravě',
        'on demand redirect'              => 'V přepravě',
        'packet under investigation'      => 'V přepravě',
        'packet investigation resolved'   => 'V přepravě',
        'ready for pickup'                => 'Připravena k vyzvednutí',
        'handed to carrier'               => 'Doručována',
        'delivery attempt'                => 'Doručována',
        'carrier first delivery attempt'  => 'Doručována',
        'courier tracking code added'     => 'Doručována',
        'zbox delivery attempt'           => 'Doručována',
        'zbox last delivery attempt'      => 'Doručována',
        'delivered'                       => 'Doručena',
        'posted back'                     => 'Na cestě zpátky',
        'rejected by recipient'           => 'Na cestě zpátky',
        # Hold expiry is not a return — Packeta still allows pickup the same day
        # (GRA-3709). Mail / return status wait for posted back / returned.
        'storage time expired'            => 'Připravena k vyzvednutí',
        'returned'                        => 'Vrácena obchodu',
        'cancelled'                       => 'Stornována',
    ];

    public static function __callStatic(string $method, array $parameters): CoreResponse
    {
        $response = new CoreResponse();
        $client = new SoapClient('http://www.zasilkovna.cz/api/soap-php-bugfix.wsdl');

        try {
            return $response->success($client->$method(
                config('parcelable.PACKETA_API_PASSWORD'),
                $parameters[0],
                $parameters[1] ?? null,
                $parameters[2] ?? null,
            ));
        } catch (SoapFault $e) {
            $message = $e->getMessage();
            if (isset($e->detail->PacketAttributesFault)) {
                $arrayOrFault = $e->detail->PacketAttributesFault->attributes->fault;
                if (is_array($arrayOrFault)) {
                    $message = $arrayOrFault[0]->fault;
                } else {
                    $message = $arrayOrFault->fault;
                }
            }

            return $response->fail($message ?? 'Prosím, řekněte mi o co jde. Díky, Ondra');
        }
    }

    /**
     * Checks the parcel status in Packeta API
     *
     * @param string|int $parcelNumber
     * @return CoreResponse
     *
     * @throws Exception
     */
    public static function getParcelStatus(string|int $parcelNumber): CoreResponse
    {
        if (!is_int($parcelNumber)) {
            $parcelNumber = intval(ltrim($parcelNumber, 'Zz'));
        }

        $response = self::packetTracking($parcelNumber);

        if ($response->success) {
            $records = $response->data->record ?? [];
            if (!is_array($records)) {
                $records = [$records];
            }

            $lastStatusObject = end($records) ?: (object)[];
            $events = ParcelTrackingEvents::fromPacketaRecords($records);

            $codeText = (string)($lastStatusObject->codeText ?? '');
            $mappedStatus = self::STATUS_MAP[$codeText] ?? null;

            if ($mappedStatus === null) {
                unset($lastStatusObject->status);
                self::notifyUnknownStatus($codeText, $parcelNumber);
            } else {
                $lastStatusObject->status = $mappedStatus;
            }

            $lastStatusObject->external_tracking_number = collect($records)
                ->pluck('externalTrackingCode')
                ->filter()
                ->first() ?: null;
            $lastStatusObject->events = $events;
            $lastStatusObject->raw_status = $codeText !== '' ? $codeText : null;

            $storedUntil = self::storedUntilForPickup($mappedStatus, $parcelNumber);
            if ($storedUntil !== null) {
                $lastStatusObject->storedUntil = $storedUntil;
            }

            $response->data = $lastStatusObject;
        }

        return $response;
    }

    /**
     * packetTracking has no storedUntil. packetStatus (CurrentStatusRecord) does.
     */
    private static function storedUntilForPickup(?string $mappedStatus, int $parcelNumber): ?string
    {
        if ($mappedStatus !== ParcelStoredUntil::PICKUP_STATUS) {
            return null;
        }

        $current = self::packetStatus($parcelNumber);
        if (!$current->success) {
            return null;
        }

        return ParcelStoredUntil::fromPacketaStoredUntil($current->data->storedUntil ?? null);
    }

    /**
     * Log every miss. Host app may digest via UnmappedCarrierStatusRecorder.
     * Status is left unset so Parcel::updateStatus keeps the previous known value.
     */
    protected static function notifyUnknownStatus(string $codeText, int|string $parcelNumber): void
    {
        Log::channel('separated')->warning('Packeta status not found', [
            'code'         => $codeText,
            'parcelNumber' => $parcelNumber,
        ]);

        UnmappedCarrierStatusRecorder::record('Packeta', $codeText, $parcelNumber);
    }

    /**
     * Creates the parcel in Packeta API
     *
     * @param Entity $entity
     * @param string $type = ''
     * @return CoreResponse
     */
    public static function createFrom(
        Entity $entity,
        string $type = ''
    ): CoreResponse {
        $type = $type ?: $entity->default_parcel_type;
        $protoParcels = [];

        foreach (range(1, $entity->parcel_count) as $i) {
            switch ($type) {
                case 'parcel':
                    # Post a parcel
                    $response = self::createPacket($entity->packeta_parcel_attributes);

                    if ($response->success) {
                        # Get and save the label
                        $protoParcel = $response->data;

                        self::getLabel($protoParcel->id, $entity->carrier_id_inferred);

                        $protoParcels[] = $protoParcel;
                    }
                    break;

                case 'claim':
                    # Make a claim
                    $response = self::createPacketClaimWithPassword([
                        'number'         => $entity->model_identifier,
                        'email'          => $entity->email,
                        'phone'          => $entity->phone,
                        'value'          => $entity->value_for_parcel,
                        'currency'       => $entity->currency,
                        'eshop'          => $entity->eshop,
                        'consignCountry' => 'CZ',
                        # Apparently Packeta doesnt care about this being hardcoded for all countries
                    ]);

                    if ($response->success) {
                        $protoParcel = $response->data;
                        $protoParcel->type = 'claim';
                        $protoParcels[] = $protoParcel;
                    }
                    break;

                default:
                    $response = new CoreResponse();
                    $response->fail('Unknown type of entity for parcel creation');
                    break;
            }
        }

        # Nest the object in an array to match the format returned bu GLS createFrom method
        $response->setData($protoParcels);

        return $response;
    }

    public static function getLabel(int $id, ?int $carrierId = null): void
    {
        if (in_array($carrierId, CarrierId::getAllowedIdsForDirectLabelPrinting())) {
            # Label is provided by the external carrier
            if ($externalCarrierData = self::packetCourierNumberV2($id)->data)
                $response = self::packetCourierLabelPdf($id, $externalCarrierData->courierNumber);
            else $response = self::packetLabelPdf($id, config('parcelable.PACKETA_LABEL_FORMAT'), 0);
        } else {
            # Label is provided by Packeta
            $response = self::packetLabelPdf($id, config('parcelable.PACKETA_LABEL_FORMAT'), 0);
        }

        if ($response?->data !== null) {
            Storage::disk('private')->put('labels/' . $id . '.pdf', $response->data);
        }
    }

    # Right after createPacket, Packeta can still have no label PDF. Wait one second and try again once.
    public static function fetchLabelWithRetry(int $id, ?int $carrierId = null): bool
    {
        $path = 'labels/' . $id . '.pdf';

        self::getLabel($id, $carrierId);
        if (Storage::disk('private')->exists($path)) return true;

        sleep(1);
        self::getLabel($id, $carrierId);

        return Storage::disk('private')->exists($path);
    }

    # Packeta bills the weight that we send in createPacket, not a measured weight. Send the real weight.
    # Order::weight is about the weight that GLS measures (median ratio 1.0, Nov 2026). 15 kg is the Packeta maximum.
    public static function declaredWeight(float $weight): float
    {
        return min(15, $weight ?: 1);
    }

    # Prices and surcharges come from the Packeta invoices (config parcelable.PACKETA_*).
    # Returns (vratka) are billed as a second parcel. This estimate does not include them.
    public static function getCostFor(ParcelableContract $parcelable): float
    {
        $weight = self::declaredWeight((float)$parcelable->weight);
        # Home delivery orders have no carrier_id. carrier_id_inferred gives the Packeta home delivery carrier of the country.
        $carrierId = (int)($parcelable->carrier_id_inferred ?? $parcelable->carrier_id) ?: null;
        $country = $parcelable->country;

        $priceList = config('parcelable.PACKETA_PRICE_LIST');
        $countryList = $priceList[$country] ?? [];
        $bands = $countryList[$carrierId ?? 'default'] ?? $countryList['default'] ?? config('parcelable.PACKETA_DEFAULT_PRICE_LIST');

        $baseCost = collect($bands)->first(fn($cost, $weightLimit) => $weight <= $weightLimit) ?? end($bands);

        $fuelSurcharge = $tollSurcharge = 0;
        $isNetwork = $carrierId
            ? in_array($carrierId, config('parcelable.PACKETA_NETWORK_CARRIERS'), true)
            : in_array($country, config('parcelable.PACKETA_NETWORK_COUNTRIES'), true);
        if ($isNetwork) {
            $fuelSurcharge = $baseCost * config('parcelable.PACKETA_FUEL_SURCHARGE');
            $tollSurcharge = ceil($weight) * config('parcelable.PACKETA_TOLL_SURCHARGE');
        }

        $codSurcharge = 0;
        if ($parcelable->is_cod) {
            $codCosts = config('parcelable.PACKETA_COD_COSTS');
            $codSurcharge = ($codCosts[$carrierId ?? $country] ?? $codCosts[$country] ?? $codCosts['default'])
                + $parcelable->price_czk * config('parcelable.PACKETA_COD_CARD_PAYMENT');
        }

        $fixedSurcharge = config('parcelable.PACKETA_FIXED_SURCHARGES')[$carrierId ?? $country] ?? 0;

        $insurance = 0;
        if ($insuranceBands = config('parcelable.PACKETA_VALUE_INSURANCE')[$carrierId ?? $country] ?? null) {
            $insurance = collect($insuranceBands)->first(fn($cost, $valueLimit) => $parcelable->price_czk <= $valueLimit) ?? end($insuranceBands);
        }

        return round($baseCost + $fuelSurcharge + $tollSurcharge + $codSurcharge + $fixedSurcharge + $insurance, 2);
    }

    /**
     * Order::whereDelivery('Zásilkovna')->where('created_at', '>', now()->subMonth())->whereNotNull('carrier_id')->pluck('carrier_id')->filter()->countBy()->sortDesc()->shuffle()->mapWithKeys(fn($v, $k)=>[Ondrejsanetrnik\Parcelable\enums\CarrierId::from($k)->name => $v])
     * Parcel::whereHas('parcelable', fn($q)=>$q->whereCarrierId(Ondrejsanetrnik\Parcelable\enums\CarrierId::LV_OMNIVA_BOX->value))->whereNotNull('external_tracking_number')->pluck('external_tracking_number')
     *
     * @param string|null $barcode
     * @return bool
     */
    public static function isBarcode(?string $barcode = null): bool
    {
        if (!$barcode) return false;

        $regexes = [
            '^Z\d{10}$', # Standard Packeta barcode
            '^[56]\d{23}$', # InPost Paczkomaty
            '^PX\d{10}$', # Poczta Polska
            '^CLFOX\d{15}$', # HU FoxPost Box
            '^H\d{19}$', # DE Hermes PP
            '^3S[A-Z]{3}\d{10}$', # NL DHL Parcel
            '^(?:PB|PN)ZDE\d{8}$', # HU Hungarian Post
            '^\d{5}[A-Z]\d{6}$', # ES MRW
        ];

        return preg_match('/' . implode('|', $regexes) . '/i', $barcode) === 1;
    }
}
