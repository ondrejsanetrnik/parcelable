<?php

namespace Ondrejsanetrnik\Parcelable;

use App\Models\Entity;
use Carbon\Carbon;
use DateTimeZone;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Ondrejsanetrnik\Core\CoreResponse;
use Ondrejsanetrnik\Parcelable\enums\CarrierId;
use SoapClient;
use SoapFault;

/**
 * @method static packetStatus(int $parcelNumber)
 * @method static packetTracking(int $parcelNumber)
 * @method static packetCourierTracking(int $packetId)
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
        'no favourite point available redirect' => 'V přepravě',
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

    /**
     * statusCode values of external carriers that mean "ready for pickup" at the point or in the box.
     * packetCourierTracking gives the code of the carrier, not a Packeta code. The docs have no list,
     * so these come from the courier tracking of real parcels (December 2026).
     * FR Colissimo gives no courier tracking ("Data is not available").
     */
    public const COURIER_READY_FOR_PICKUP = [
        'bebpostpickup'        => ['410'],
        'bgboxnowbox'          => ['final-destination'],
        'bgecontpickupdirect'  => ['in_delivery_office'],
        'bgspeedyoffice'       => ['134'],
        'dehermesdirectpickup' => ['55-1-5'],
        'esmrwpickup'          => ['07', '70'],
        'greltapickup'         => ['9972'],
        'grboxnowbox'          => ['final-destination'],
        'hrboxnowbox'          => ['final-destination'],
        'hufoxpostbox'         => ['OPERIN'],
        'hupostpickup'         => ['Mail item available for collection at post office'],
        'itbartolinipickup'    => ['722'],
        'itpostpickup'         => ['ARP'],
        'itpostpoint'          => ['ARP'],
        'ltpostbox'            => ['PARCEL_DELIVERED'],
        'nlbpostdhlpickup'     => ['410'],
        'plpaczkomaty'         => ['ready_to_pickup', 'stack_in_box_machine'],
        'plpostpickup'         => ['Ready for pick up at the point'],
        'ptmrwpickup'          => ['07'],
        'rosamedaybox'         => ['78'],
        'sepostnordpickup'     => ['z114', '1'],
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
     * The time when the external carrier made the parcel ready for pickup, in the app timezone.
     * Packeta tracking stops at "handed to carrier" for these parcels. Data is null if the carrier has no such row.
     */
    public static function getCourierReadyForPickupAt(string|int $parcelNumber): CoreResponse
    {
        if (!is_int($parcelNumber)) {
            $parcelNumber = intval(ltrim($parcelNumber, 'Zz'));
        }

        $response = self::packetCourierTracking($parcelNumber);
        if (!$response->success) {
            return $response;
        }

        $records = $response->data->record ?? [];
        if (!is_array($records)) {
            $records = [$records];
        }

        $readyAt = null;
        foreach ($records as $record) {
            $carrierClass = (string)($record->carrierClass ?? '');
            if (!in_array((string)($record->statusCode ?? ''), self::COURIER_READY_FOR_PICKUP[$carrierClass] ?? [], true)) {
                continue;
            }

            # The docs say: the time is the local time of the carrier. carrierClass starts with the country code.
            $at = Carbon::parse((string)$record->dateTime, self::carrierTimezone($carrierClass))->setTimezone(config('app.timezone'));
            if (!$readyAt || $at->lt($readyAt)) {
                $readyAt = $at;
            }
        }

        $carrierClass = (string)($records[0]->carrierClass ?? '');
        if ($carrierClass !== '' && !isset(self::COURIER_READY_FOR_PICKUP[$carrierClass])
            && Cache::add('packeta-courier-unknown-carrier:' . $carrierClass, true, now()->addDay())) {
            Log::channel('separated')->warning('Packeta courier carrier has no ready-for-pickup codes', [
                'carrierClass' => $carrierClass,
                'parcelNumber' => $parcelNumber,
                'statuses'     => array_map(fn($record) => ($record->statusCode ?? '') . ' | ' . ($record->externalStatusName ?? ''), $records),
            ]);
        }

        $response->data = $readyAt;

        return $response;
    }

    private static function carrierTimezone(string $carrierClass): string
    {
        $zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper(substr($carrierClass, 0, 2)));
        foreach ($zones as $zone) {
            if (str_starts_with($zone, 'Europe/')) {
                return $zone;
            }
        }

        return 'Europe/Prague';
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

    # Some contracts have no insurance only if each parcel declares at most a limit (config parcelable.PACKETA_MAX_DECLARED_VALUE).
    # The limit is in the national currency of the country, the same currency as the packet.
    public static function declaredValue(float $value, ?int $carrierId): float
    {
        $limit = config('parcelable.PACKETA_MAX_DECLARED_VALUE')[$carrierId ?? 0] ?? null;

        return $limit === null ? $value : min($value, $limit);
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

        # Carriers of CarrierId::getAllowedIdsForDirectLabelPrinting() print their own label. All other carriers get the Z label.
        # The patterns come from the barcodes on real labels (Dec 2026). They must not overlap with GLS, DPD and Allegro One.
        $regexes = [
            '^Z\d{10}$', # Standard Packeta barcode
            '^[56]\d{23}$', # InPost Paczkomaty
            '^PX\d{10}$', # Poczta Polska
            '^CLFOX\d{15}$', # HU FoxPost Box
            '^H\d{19}$', # DE Hermes PP and HD
            '^(?:JJD\d{18}|00340434\d{12})$', # DE DHL HD. Check the format on the first real label.
            '^3S[A-Z]{3}\d{10}$', # NL DHL Parcel
            '^P[A-Z]{3}\d{9}(?:\d{13})?$', # HU Hungarian Post, the label adds 13 digits
            '^\d{5}[A-Z]\d{6}$', # ES/PT MRW tracking number
            '^\d{12}[A-Z]\d{9}$', # ES/PT MRW label
            '^[A-Z]{2}\d{9}[A-Z]{2}$', # UPU S10 (Omniva LV/LT/EE, Lithuanian Post)
            '^\d[A-Z]{5}\d{12}$', # RO Sameday: AWB and parcel number
            '^32\d{22}$', # BE bpost
            '^RTZ\d[A-Z]{2}\d{3}[A-Z]\d{6}$', # IT Poste Punto Poste: RTZ and the tracking number
            '^%?\d{10}[A-Z]\d{16}$', # FR Colissimo, scanners can drop the "%"
            '^\d{16}[A-Z]\d{4}$', # RO FAN Courier
            '^\d{22}$', # AT Austrian Post
        ];

        return preg_match('/' . implode('|', $regexes) . '/i', $barcode) === 1;
    }
}
