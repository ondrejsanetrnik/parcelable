<?php

namespace Ondrejsanetrnik\Parcelable;

use App\Models\Entity;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ondrejsanetrnik\Core\CoreResponse;

/**
 * DPD přes vlastní smlouvu (DPD GeoAPI). Odesílatel = registrovaná adresa (it4emId).
 * Výdejní místo: až doplníte widget, ukládejte PUDO ID do {@see Entity::$packeta}.
 */
class Dpd
{
    use Concerns\DpdParcelIdentifier;

    # GeoAPI internal CustomerID is short; DPD customer number (DSW) is much longer.
    private const CUSTOMER_INTERNAL_ID_MAX_LENGTH = 6;

    # GeoAPI references: up to 4 strings, max 35 chars each (shipment + parcel level).
    private const REFERENCE_MAX_LENGTH = 35;

    # Baselinker Alza Trade delivery_method values (synced to orders.carrier_id).
    private const ALZA_CARRIER_HOME = 'DPD-DPD';

    private const ALZA_CARRIER_BOX = 'DPD-DPDALZABOX';

    private const ALZA_CARRIER_SUPPLIER = 'DPD-Supplier';

    # DPD numeric destination country on barcode.
    private const BARCODE_COUNTRY_CZ = '203';

    private const BARCODE_COUNTRY_SK = '703';

    # IT4EM product codes embedded in the DPD label barcode (must match GeoAPI / printed label).
    private const IT4EM_SERVICE_HOME = 327;

    private const IT4EM_SERVICE_HOME_COD = 329;

    private const IT4EM_SERVICE_BOX = 337;

    private const IT4EM_SERVICE_SUPPLIER = 101;

    # GeoAPI: code 13 finalizes the lifecycle for delivery to consignee OR back to sender.
    private const DELIVERED_STATUS_CODE = '13';

    # Keys are event descriptions, not statusCode — GeoAPI reuses codes
    # (10 = hub scan AND "picked up by recipient" at a pickup point).
    public const STATUS_MAP = [
        'Parcel is delivered to recipient'                    => 'Doručena',
        'Parcel is delivered to consignee'                    => 'Doručena',
        'Delivered'                                           => 'Doručena',
        'Parcel was picked up by consignee from Pickup point' => 'Doručena',
        'Parcel was picked up by recipient'                   => 'Doručena',
        # Pickup point handed the parcel to the consignee without a scan.
        'Issued without scan - with COD'                      => 'Doručena',
        'Issued without scan - without COD'                   => 'Doručena',
        'Delivered to pickup point'                           => 'Připravena k vyzvednutí',
        'Locker ready to pickup'                              => 'Připravena k vyzvednutí',
        'Parcel picked up by delivery driver'                 => 'Doručována',
        'Ready for delivery'                                  => 'Doručována',
        'Parcel delivery attempt failed'                      => 'Doručována',
        # Failed attempt — parcel is back at depot for another try, not a return to sender.
        'Parcel is returned to delivery depot by driver'      => 'Doručována',
        'Parcel has been given additional information'        => 'V přepravě',
        'Accepted on delivery Depot'                          => 'V přepravě',
        'Parcel is scanned on hub'                            => 'V přepravě',
        'Parcel is at the warehouse waiting for delivery'     => 'V přepravě',
        'Parcel is between dispatch and delivery depot'       => 'V přepravě',
        'Loading scan'                                        => 'V přepravě',
        # A real return scan comes later. "Na cestě zpátky" here sends the return e-mail to the customer too early.
        'Parcel was refused'                                  => 'V přepravě',
        'Parcel was not dispatched'                           => 'V přepravě',
        'Inbound Anomaly/Incident'                            => 'V přepravě',
        # Ambiguous: may forward to another depot OR return — sticky return covers real returns.
        'Parcel arrived to wrong depot, it is forwarded to another depot or returned to sender' => 'V přepravě',
        'Parcel accepted on dispatch depot from driver'       => 'Přijata k přepravě',
        'Parcel accepted on dispatch depot'                   => 'Přijata k přepravě',
        'Driver picked up parcel from sender'                 => 'Přijata k přepravě',
        'Delivered to pickup point'                           => 'Připravena k vyzvednutí',
        'Locker ready to pickup'                              => 'Připravena k vyzvednutí',
        'Předáno příjemci'                                    => 'Doručena',
        'Předáno do rukou'                                    => 'Doručena',
        'Zásilka doručena'                                    => 'Doručena',
        'Zásilka doručena příjemci'                           => 'Doručena',
        'Ready for return to The courier'                     => 'Na cestě zpátky',
        'Returned to The courier'                             => 'Na cestě zpátky',
        'Parcel is returned to sender'                        => 'Na cestě zpátky',
        'Returning to Sender'                                 => 'Na cestě zpátky',
        'Returned to Sender'                                  => 'Na cestě zpátky',
        'Vráceno odesílateli'                                 => 'Na cestě zpátky',
        # Known depot noise. latestMappableEvent skips these, so a real scan stays.
        # The map entry stops the weekly unmapped report when no real scan exists.
        'Parcel was not stocked - with COD'                   => 'V přepravě',
        'Parcel was not stocked - without COD'                => 'V přepravě',
        'Parcel was damaged - without COD'                    => 'V přepravě',
        'Parcel was dispatched'                               => 'V přepravě',
        'End of exception - with COD'                         => 'V přepravě',
        'End of exception - without COD'                      => 'V přepravě',
        'Expired storage time - with COD'                     => 'V přepravě',
        'Expired storage time - without COD'                  => 'V přepravě',
        'Resend sms notification'                             => 'V přepravě',
        'N/A'                                                 => 'V přepravě',
    ];

    # GeoAPI noise — skip when choosing current status so code 18 cannot hide pickup.
    # Pickup point codes 71 and 81–96 come also after delivery or return. If mapped, they move a delivered parcel back to "V přepravě".
    private const INFORMATIONAL_STATUS_DESCRIPTIONS = [
        'Parcel has been given additional information',
        'Shipment expiration is updated',
        'N/A',
        'Unknown parcel status. Please contact our support',
        'Parcel was dispatched',
        'Parcel was not stocked - with COD',
        'Parcel was not stocked - without COD',
        'Parcel was damaged - with COD',
        'Parcel was damaged - without COD',
        'Expired storage time - with COD',
        'Expired storage time - without COD',
        'End of exception - with COD',
        'End of exception - without COD',
        'Resend sms notification',
    ];

    # Match by description only — DPD reuses numeric codes (e.g. 6 vs 06) for unrelated events.
    # Do not include ambiguous "wrong depot... or returned to sender" here.
    private const RETURN_STATUS_DESCRIPTIONS = [
        'Ready for return to The courier',
        'Returned to The courier',
        'Parcel is returned to sender',
        'Returning to Sender',
        'Returned to Sender',
        'Vráceno odesílateli',
    ];

    private const PICKUP_WAIT_DESCRIPTIONS = [
        'Delivered to pickup point',
        'Locker ready to pickup',
    ];

    private const PICKED_UP_BY_CONSIGNEE_DESCRIPTIONS = [
        'Parcel was picked up by consignee from Pickup point',
        'Parcel was picked up by recipient',
        'Issued without scan - with COD',
        'Issued without scan - without COD',
    ];

    private const AMBIGUOUS_DELIVERED_DESCRIPTIONS = [
        'Parcel is delivered to recipient',
        'Parcel is delivered to consignee',
        'Delivered',
        'Předáno příjemci',
        'Předáno do rukou',
        'Zásilka doručena',
        'Zásilka doručena příjemci',
    ];

    public static function getCostFor(ParcelableContract $parcelable): float
    {
        $weight = $parcelable->weight * config('parcelable.DPD_WEIGHT_MULTIPLIER');
        $service = $parcelable->delivery === 'DPD Pickup' ? 'pickup' : 'private';
        $priceList = config('parcelable.DPD_PRICE_LIST');
        $bands = ($priceList[$parcelable->country] ?? $priceList['DE'])[$service];

        $baseCost = collect($bands)->first(fn($cost, $weightLimit) => $weight <= $weightLimit) ?? end($bands);
        $fuelSurcharge = $baseCost * config('parcelable.DPD_FUEL_SURCHARGE');
        $tollSurcharge = ceil($weight) * config('parcelable.DPD_TOLL_SURCHARGE');
        $codSurcharge = $parcelable->is_cod ? config('parcelable.DPD_COD_COSTS') : 0;

        return round($baseCost + $fuelSurcharge + $tollSurcharge + $codSurcharge, 2);
    }

    public static function createFrom(
        Entity $entity,
        string $type = ''
    ): CoreResponse {
        $coreResponse = new CoreResponse();

        $type = $type ?: $entity->default_parcel_type;
        if ($type === 'claim') return $coreResponse->fail('Reklamační zásilka DPD GeoAPI zatím není podporována.');

        $account = self::accountFor($entity);
        if (!$account['customer_id']) {
            return $coreResponse->fail('Chybí DPD účet pro eshop ' . ($entity->eshop ?? '?') . ' (config parcelable.DPD_ACCOUNTS).');
        }

        try {
            $payload = self::splitForPickupPoint(self::buildShipmentPayload($entity), $entity);
        } catch (\RuntimeException $e) {
            return $coreResponse->fail($e->getMessage());
        }

        $response = self::http($account)->post(self::baseUrl() . '/shipments', $payload);

        if ($response->failed()) {
            return $coreResponse->fail(self::formatHttpError('Vytvoření zásilky DPD', $response));
        }

        $data = $response->json();
        if (!is_array($data) || count($data) !== count($payload) || !isset($data[0]['parcels'][0])) {
            return $coreResponse->fail('Neočekávaná odpověď DPD při vytváření zásilky.');
        }

        $protoParcels = [];

        // Víc zásilek v odpovědi je jen u výdejního místa rozděleného na jednobalíkové zásilky.
        foreach (array_merge(...array_map(fn($shipment) => $shipment['parcels'] ?? [], $data)) as $parcel) {
            $mainNr = $parcel['parcelNumbers']['main'] ?? null;
            if (!$mainNr) {
                return $coreResponse->fail('DPD nevrátilo číslo zásilky (parcelNumbers.main).');
            }

            $labelResponse = self::http($account)->withHeaders([
                'Accept' => 'application/pdf',
            ])->post(self::baseUrl() . '/parcels/labels', [
                'printType'       => 'PDF',
                'printProperties' => [
                    'pageSize'      => config('parcelable.DPD_LABEL_PAGE_SIZE', 'A6'),
                    'labelsPerPage' => (int)config('parcelable.DPD_LABELS_PER_PAGE', 1),
                ],
                'parcels' => [
                    ['parcelNumber' => $mainNr],
                ],
            ]);

            if ($labelResponse->failed()) {
                return $coreResponse->fail(self::formatHttpError('Tisk štítku DPD', $labelResponse));
            }

            $pdf = $labelResponse->body();
            if ($pdf === '' || str_starts_with(ltrim($pdf), '{')) {
                return $coreResponse->fail('Chyba při stažení PDF štítku DPD.');
            }

            $labelName = str_replace('*', '-', $mainNr) . '.pdf';
            Storage::disk('private')->put('labels/' . $labelName, $pdf);

            $protoParcels[] = (object)[
                'id' => $mainNr,
            ];
        }

        return $coreResponse->success($protoParcels);
    }

    /**
     * Výdejní místo (služba D-B2C-PSD) neumí víc balíků v jedné zásilce, GeoAPI vrací
     * MpsDisallowedError (objednávka 492894, 3 balíky, 10. 11. 2026). Proto se pošle jedna
     * zásilka na balík, všechny na stejné výdejní místo, a zákazník dostane avízo ke každému.
     * Dobírka se rozpočítá na zásilky, jinak by ji zaplatil třikrát.
     *
     * @param array<string, mixed> $payload
     * @return array<int, array<string, mixed>>
     */
    private static function splitForPickupPoint(array $payload, Entity $entity): array
    {
        $parcels = $payload['parcels'];
        $isPickup = !CarrierClassResolver::isAlzaSource($entity) && self::defaultPickupPoint($entity) !== '';

        if (!$isPickup || count($parcels) < 2) {
            return [$payload];
        }

        $shipments = [];
        foreach ($parcels as $parcel) {
            $shipment = $payload;
            $shipment['parcels'] = [$parcel];

            if (isset($shipment['services']['cashOnDelivery']['amountCents'])) {
                $shipment['services']['cashOnDelivery']['amountCents'] = (int)round(
                    $shipment['services']['cashOnDelivery']['amountCents'] / count($parcels)
                );
            }

            $shipments[] = $shipment;
        }

        return $shipments;
    }

    private static function buildShipmentPayload(Entity $entity): array
    {
        $account = self::accountFor($entity);
        $parcelCount = max(1, (int)($entity->parcel_count ?: 1));
        $weightGrams = max(1, (int)round($entity->weight * 1000));
        $weightPerParcel = (int)max(1, round($weightGrams / $parcelCount));
        $references = self::orderReferences($entity);

        $parcels = [];
        for ($i = 1; $i <= $parcelCount; $i++) {
            $parcel = [
                'weightGrams' => $weightPerParcel,
                'references'  => self::parcelReferences($references, $i, $parcelCount),
            ];
            $valueCzk = (float)($entity->value_for_parcel ?? 0);
            # GeoAPI přijímá additional insurance jen v CZK
            if ($valueCzk > 0 && self::normalizeCountry($entity->country) === 'CZ') {
                $parcel['additionalServices']['insurance'] = [
                    'amountCents' => (int)round($valueCzk * 100),
                    'currency'    => 'CZK',
                ];
            }
            $parcels[] = $parcel;
        }

        $receiverName = Str::limit(trim($entity->name ?: 'Zákazník'), 35, '');
        $contactPerson = Str::limit(trim(Str::before($entity->name, ' ') ?: $receiverName), 35, '');
        if (mb_strlen($contactPerson) < 2) {
            $contactPerson = Str::limit(trim($receiverName ?: 'Zákazník'), 35, '');
        }

        $shipmentReferences = [
            'ref1' => self::limitReference($references['primary']),
        ];
        if ($references['secondary'] !== null) {
            $shipmentReferences['ref2'] = self::limitReference($references['secondary']);
        }

        $payload = [
            'customer'     => self::buildCustomerIdent($account),
            'shipmentType' => 'Standard',
            'references'   => $shipmentReferences,
            'sender'       => [
                'it4emId' => $account['sender_it4em_id'],
            ],
            'receiver' => [
                'info' => [
                    'name1'   => $receiverName,
                    'contact' => array_filter([
                        'person' => $contactPerson,
                        'phone'  => self::normalizePhone($entity->phone),
                        'email'  => $entity->email ?: null,
                    ]),
                ],
                'address' => [
                    'street'     => Str::limit(trim($entity->street ?: '—'), 255, ''),
                    'postalCode' => preg_replace('/\s+/', '', (string)($entity->postal_code ?? '')),
                    'city'       => Str::limit(trim($entity->city ?: '—'), 255, ''),
                    'country'    => ['isoAlpha2' => self::normalizeCountry($entity->country)],
                ],
            ],
            'parcels'  => $parcels,
            'services' => self::buildServices($entity),
        ];

        return $payload;
    }

    /**
     * Alza marketplace orders use external_id (Baselinker external_order_id) on the label;
     * our internal order id is kept as a secondary reference when both fit.
     *
     * @return array{primary: string, secondary: string|null}
     */
    private static function orderReferences(Entity $entity): array
    {
        $internalId = (string)$entity->id;
        $externalId = trim((string)($entity->external_id ?? ''));

        if (CarrierClassResolver::isAlzaSource($entity) && $externalId !== '') {
            return [
                'primary'   => $externalId,
                'secondary' => $internalId,
            ];
        }

        return [
            'primary'   => $internalId,
            'secondary' => null,
        ];
    }

    /**
     * @param array{primary: string, secondary: string|null} $references
     * @return array<string, string>
     */
    private static function parcelReferences(array $references, int $parcelIndex, int $parcelCount): array
    {
        $suffix = $parcelCount > 1 ? '-' . $parcelIndex : '';
        $primary = self::limitReference($references['primary'] . $suffix);

        $parcelReferences = [
            'ref1' => $primary,
            # DPD label PDF/ZPL uses ref3/ref4 for printed REF fields.
            'ref3' => $primary,
        ];

        if ($references['secondary'] !== null) {
            $parcelReferences['ref4'] = self::limitReference($references['secondary'] . $suffix);
        }

        return $parcelReferences;
    }

    private static function limitReference(string $reference): string
    {
        return Str::limit($reference, self::REFERENCE_MAX_LENGTH, '');
    }

    /**
     * GeoAPI service elements → IT4EM product on label (Alza Trade contract):
     * 327/329 home (notification, optional COD), 337 box (pickupPoint + notification), 101 supplier (empty services).
     *
     * @return array<string, mixed>|object
     */
    private static function buildServices(Entity $entity): array|object
    {
        if (CarrierClassResolver::isAlzaSource($entity)) {
            return self::buildAlzaTradeServices($entity);
        }

        $services = self::codService($entity);

        $pudo = self::defaultPickupPoint($entity);
        if ($pudo !== '') {
            $services['pickupPoint'] = $pudo;
        }

        # GeoAPI rejects PickupPoint without Notification (InvalidServiceCombination).
        if ($pudo !== '' || config('parcelable.DPD_NOTIFICATION', false)) {
            $services['notification'] = true;
        }

        return $services === [] ? (object)[] : $services;
    }

    /**
     * Alza Trade: carrier_id from Baselinker delivery_method (see GET /shipping-services examples).
     */
    /**
     * IT4EM service digit triplet in the DPD barcode (Baselinker / Alza full package number).
     */
    public static function it4emServiceCodeForBaselinker(Entity $entity): int
    {
        if (CarrierClassResolver::isAlzaSource($entity)) {
            return self::alzaIt4emServiceCode($entity);
        }

        if (($entity->delivery ?? '') === 'DPD Pickup' && trim((string)($entity->packeta ?? '')) !== '') {
            return self::IT4EM_SERVICE_BOX;
        }

        if ($entity->is_cod) {
            return self::IT4EM_SERVICE_HOME_COD;
        }

        return self::IT4EM_SERVICE_HOME;
    }

    /**
     * Builds DPD Code 128 payload for Baselinker: % + PSČ(7) + tracking(14) + služba(3) + země(3).
     * GeoAPI returns only parcelNumbers.main (14 digits); full form matches the physical label barcode.
     */
    public static function fullBarcodeForBaselinker(object $entity, string $trackingNumber): string
    {
        $normalized = ltrim(rtrim($trackingNumber, '°'), '%');

        if (preg_match('/^\d{27}$/', $normalized)) {
            return '%' . $normalized;
        }

        if (preg_match('/^\d{28}$/', $normalized)) {
            return '%' . substr($normalized, 1);
        }

        $main = preg_replace('/\D/', '', self::trackingNumberFromBarcode($trackingNumber));
        if (strlen($main) !== 14) {
            return $trackingNumber;
        }

        $postcode = self::postcodeFieldForBarcode($entity->postal_code ?? null);
        $service = str_pad((string)self::it4emServiceCodeForBaselinker($entity), 3, '0', STR_PAD_LEFT);
        $country = self::destinationCountryCodeForBarcode($entity->country ?? 'CZ');

        return '%' . $postcode . $main . $service . $country;
    }

    private static function postcodeFieldForBarcode(?string $postalCode): string
    {
        $digits = preg_replace('/\D/', '', (string)$postalCode);
        if ($digits === '') {
            $digits = '0';
        }

        return str_pad(substr($digits, -7), 7, '0', STR_PAD_LEFT);
    }

    private static function destinationCountryCodeForBarcode(?string $country): string
    {
        return match (strtoupper(trim((string)$country))) {
            'CZ'    => self::BARCODE_COUNTRY_CZ,
            'SK'    => self::BARCODE_COUNTRY_SK,
            default => self::BARCODE_COUNTRY_CZ,
        };
    }

    private static function buildAlzaTradeServices(Entity $entity): array|object
    {
        $services = self::codService($entity);
        $method = self::resolvedAlzaCarrierMethod($entity);

        if ($method === self::ALZA_CARRIER_SUPPLIER) {
            # 101 — GeoAPI example uses empty services (no notification, no pickupPoint).
            return $services === [] ? (object)[] : $services;
        }

        if ($method === self::ALZA_CARRIER_BOX || str_contains($method, 'ALZABOX') || str_contains($method, 'DPDALZABOX')) {
            $pudo = self::requirePickupPointId($entity, $method ?: self::ALZA_CARRIER_BOX);
            if ($pudo !== '') {
                $services['pickupPoint'] = $pudo;
            }
            $services['notification'] = true;

            return $services;
        }

        # DPD-DPD (and fallback): 327/329 — notification only, never packeta on home delivery.
        $services['notification'] = true;

        return $services;
    }

    private static function resolvedAlzaCarrierMethod(Entity $entity): string
    {
        $method = trim((string)($entity->carrier_id ?? ''));

        if ($method === '' || !str_starts_with($method, 'DPD-')) {
            return self::inferAlzaCarrierId($entity, $method);
        }

        return $method;
    }

    private static function alzaIt4emServiceCode(Entity $entity): int
    {
        $method = self::resolvedAlzaCarrierMethod($entity);

        if ($method === self::ALZA_CARRIER_SUPPLIER) {
            return self::IT4EM_SERVICE_SUPPLIER;
        }

        if ($method === self::ALZA_CARRIER_BOX || str_contains($method, 'ALZABOX') || str_contains($method, 'DPDALZABOX')) {
            return self::IT4EM_SERVICE_BOX;
        }

        if ($entity->is_cod) {
            return self::IT4EM_SERVICE_HOME_COD;
        }

        return self::IT4EM_SERVICE_HOME;
    }

    private static function inferAlzaCarrierId(Entity $entity, string $method): string
    {
        if ($method !== '') {
            return $method;
        }

        $packeta = trim((string)($entity->packeta ?? ''));
        if ($packeta !== '' && str_starts_with(strtoupper($packeta), 'CZ')) {
            return self::ALZA_CARRIER_BOX;
        }

        if ($packeta !== '' && str_starts_with(strtoupper($packeta), 'AL')) {
            return self::ALZA_CARRIER_SUPPLIER;
        }

        return self::ALZA_CARRIER_HOME;
    }

    /**
     * @return array<string, mixed>
     */
    private static function codService(Entity $entity): array
    {
        if (!$entity->is_cod) {
            return [];
        }

        $currency = $entity->national_currency ?: 'CZK';
        $parcelCount = max(1, (int)($entity->parcel_count ?: 1));
        $amountCents = (int)round((float)$entity->cod_for_parcel * $parcelCount * 100);

        $cashOnDelivery = [
            'amountCents' => $amountCents,
            'currency'    => $currency,
            # GeoAPI PaymentType: Cash is retired 2027-02-01; recipient picks cash or card at handover.
            'payment'     => 'CashOrCard',
        ];

        # Payout VS. Alza keeps the parcel number — their pairing reads the reference fields.
        $variableSymbol = self::codVariableSymbol($entity);
        if ($variableSymbol !== null) {
            $cashOnDelivery['variableSymbol'] = $variableSymbol;
        }

        return [
            'cashOnDelivery' => $cashOnDelivery,
        ];
    }

    /**
     * GeoAPI cashOnDelivery.variableSymbol (max 10). Empty → DPD pays out under the parcel number.
     */
    private static function codVariableSymbol(Entity $entity): ?string
    {
        if (CarrierClassResolver::isAlzaSource($entity)) {
            return null;
        }

        $symbol = (string)$entity->id;
        if ($symbol === '' || strlen($symbol) > 10 || !ctype_digit($symbol)) {
            return null;
        }

        return $symbol;
    }

    private static function defaultPickupPoint(Entity $entity): string
    {
        if (($entity->delivery ?? '') !== 'DPD Pickup') {
            return '';
        }

        return trim((string)($entity->packeta ?? ''));
    }

    private static function requirePickupPointId(Entity $entity, string $context): string
    {
        $pudo = trim((string)($entity->packeta ?? ''));
        if ($pudo === '') {
            throw new \RuntimeException(
                'DPD Alza Trade box: chybí pickup point ID (packeta) pro objednávku ' . $entity->id . ' [' . $context . ']'
            );
        }

        return $pudo;
    }

    private static function normalizePhone(?string $phone): string
    {
        $p = preg_replace('/\s+/', '', (string)$phone);

        return $p !== '' ? Str::limit($p, 31, '') : '000000000';
    }

    private static function normalizeCountry(?string $country): string
    {
        $c = strtoupper(trim((string)$country));

        return strlen($c) === 2 ? $c : 'CZ';
    }

    public static function getParcelStatus(int|string $parcelNumber, Entity $entity): CoreResponse
    {
        $response = new CoreResponse();

        $parcelNumber = is_string($parcelNumber) ? preg_replace('/\s+/', '', $parcelNumber) : (string)$parcelNumber;

        $http = self::http(self::accountFor($entity))->get(self::baseUrl() . '/parcels/' . rawurlencode($parcelNumber) . '/tracking');

        if ($http->failed()) {
            return $response->fail(self::formatHttpError('Stav zásilky DPD', $http));
        }

        $json = $http->json();
        $events = $json['parcelEvents'] ?? null;
        if (!is_array($events) || $events === []) {
            Log::channel('separated')->warning('DPD tracking has no parcelEvents', [
                'parcelNumber' => $parcelNumber,
            ]);

            return $response->fail('DPD nevrátilo žádné události sledování.');
        }

        $mapped = self::mapStatusFromParcelEvents($events, $parcelNumber, $entity);
        $trackingEvents = ParcelTrackingEvents::fromDpdParcelEvents($events);

        $statusObject = (object)[
            'status'     => $mapped,
            'raw_status' => $trackingEvents[0]['description'] ?? null,
            'events'     => $trackingEvents,
        ];

        if ($mapped === ParcelStoredUntil::PICKUP_STATUS) {
            $storedUntil = ParcelStoredUntil::fromDpdParcelEvents($events);
            if ($storedUntil !== null) {
                $statusObject->storedUntil = $storedUntil;
            }
        }

        return $response->success($statusObject);
    }

    /**
     * Maps DPD GeoAPI parcelEvents to an internal parcel status.
     * When any return-to-sender event exists in history, later "delivered" means
     * delivered back to us (same trap GLS has), and intermediate depot scans
     * must stay on "Na cestě zpátky" instead of falling back to "V přepravě".
     *
     * @param array<int, array<string, mixed>> $events
     */
    public static function mapStatusFromParcelEvents(array $events, ?string $parcelNumber = null, ?Entity $entity = null): string
    {
        usort($events, function ($a, $b): int {
            try {
                $aTs = \Carbon\Carbon::parse((string)($a['createdAt'] ?? ''))->getTimestamp();
            } catch (\Throwable) {
                $aTs = 0;
            }
            try {
                $bTs = \Carbon\Carbon::parse((string)($b['createdAt'] ?? ''))->getTimestamp();
            } catch (\Throwable) {
                $bTs = 0;
            }

            return $bTs <=> $aTs;
        });

        $latest = self::latestMappableEvent($events);
        $desc = self::normalizeEventDescription($latest['status']['description'] ?? '');
        $code = (string)($latest['status']['statusCode'] ?? '');

        $mapped = self::STATUS_MAP[$desc] ?? self::STATUS_MAP[$desc . '.'] ?? null;
        if ($mapped === null && $code === self::DELIVERED_STATUS_CODE) {
            $mapped = 'Doručena';
        }
        if ($mapped === null) {
            self::notifyUnknownStatus($desc, $code, $parcelNumber);
            $mapped = 'V přepravě';
        }

        if (self::eventsContainReturnToSender($events)) {
            # DPD often labels return-to-sender handover as "delivered to recipient" (code 13).
            if ($mapped === 'Doručena') {
                return 'Vrácena obchodu';
            }

            if (in_array($mapped, [
                'V přepravě',
                'Přijata k přepravě',
                'Čeká na vyzvednutí kurýrem',
                ParcelStoredUntil::PICKUP_STATUS,
            ], true)) {
                return 'Na cestě zpátky';
            }

            return $mapped;
        }

        # Pickup-point arrival is often "delivered to recipient" (code 13). That is not a customer pickup.
        if (
            $mapped === 'Doručena'
            && self::isAmbiguousDeliveredEvent($desc, $code)
            && self::shipmentWaitedAtPickupPoint($events, $entity)
            && !self::eventsContainPickedUpByConsignee($events)
        ) {
            return ParcelStoredUntil::PICKUP_STATUS;
        }

        return $mapped;
    }

    /**
     * Log every miss. Host app may digest via UnmappedCarrierStatusRecorder.
     */
    private static function notifyUnknownStatus(string $description, string $code, ?string $parcelNumber): void
    {
        Log::channel('separated')->warning('DPD status not mapped', [
            'description'  => $description,
            'statusCode'   => $code,
            'parcelNumber' => $parcelNumber,
        ]);

        $label = $description !== '' ? $description : '(empty)';
        if ($code !== '') {
            $label .= " [{$code}]";
        }

        UnmappedCarrierStatusRecorder::record('DPD', $label, $parcelNumber ?? '');
    }

    /**
     * @param array<int, array<string, mixed>> $events
     */
    private static function eventsContainReturnToSender(array $events): bool
    {
        foreach ($events as $event) {
            $description = self::normalizeEventDescription($event['status']['description'] ?? '');
            if ($description === '') {
                continue;
            }

            if (in_array($description, self::RETURN_STATUS_DESCRIPTIONS, true)) {
                return true;
            }

            if (in_array($description . '.', self::RETURN_STATUS_DESCRIPTIONS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $events
     */
    private static function eventsContainPickedUpByConsignee(array $events): bool
    {
        foreach ($events as $event) {
            $description = self::normalizeEventDescription($event['status']['description'] ?? '');
            if (in_array($description, self::PICKED_UP_BY_CONSIGNEE_DESCRIPTIONS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $events
     */
    private static function shipmentWaitedAtPickupPoint(array $events, ?Entity $entity): bool
    {
        $delivery = trim((string)($entity->delivery ?? ''));
        if ($delivery === 'DPD Pickup' || $delivery === 'Vyzvednutí DPD') {
            return true;
        }

        if (trim((string)($entity->packeta ?? '')) !== '') {
            return true;
        }

        foreach ($events as $event) {
            $description = self::normalizeEventDescription($event['status']['description'] ?? '');
            if (in_array($description, self::PICKUP_WAIT_DESCRIPTIONS, true)) {
                return true;
            }

            if (str_contains($description, 'Pickup point') || str_contains($description, 'pickup point')) {
                return true;
            }
        }

        return false;
    }

    private static function isAmbiguousDeliveredEvent(string $description, string $code): bool
    {
        if (in_array($description, self::AMBIGUOUS_DELIVERED_DESCRIPTIONS, true)) {
            return true;
        }

        return $description === '' && $code === self::DELIVERED_STATUS_CODE;
    }

    /**
     * Newest-first events, skipping GeoAPI noise that otherwise hides pickup/delivery
     * when it shares a timestamp with the real scan (code 18 vs recipient pickup).
     *
     * @param array<int, array<string, mixed>> $events
     * @return array<string, mixed>
     */
    private static function latestMappableEvent(array $events): array
    {
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $description = self::normalizeEventDescription($event['status']['description'] ?? '');
            if ($description === '' || in_array($description, self::INFORMATIONAL_STATUS_DESCRIPTIONS, true)) {
                continue;
            }

            return $event;
        }

        $fallback = $events[0] ?? [];

        return is_array($fallback) ? $fallback : [];
    }

    private static function normalizeEventDescription(?string $description): string
    {
        # GeoAPI sometimes sends double spaces ("Issued without scan  - without COD").
        return rtrim(trim(preg_replace('/\s+/', ' ', (string)$description)), '.');
    }

    /**
     * GeoAPI CustomerIdent: either internal CustomerID (`id`) or DPD customer number (`dsw`).
     *
     * @param array{customer_id: string} $account
     * @return array{dsw: string}|array{id: int}
     */
    private static function buildCustomerIdent(array $account): array
    {
        $customerId = trim((string)($account['customer_id'] ?? ''));
        if ($customerId === '') {
            return [];
        }

        if (strlen($customerId) > self::CUSTOMER_INTERNAL_ID_MAX_LENGTH) {
            return ['dsw' => $customerId];
        }

        return ['id' => (int)$customerId];
    }

    /**
     * @return array{api_key: string, customer_id: string, sender_it4em_id: int}
     */
    private static function accountFor(Entity $entity): array
    {
        $raw = config('parcelable.DPD_ACCOUNTS')[(string)$entity->eshop] ?? [];
        $test = (bool)config('parcelable.DPD_USE_TEST_ENV');

        return [
            'api_key'         => (string)($test ? ($raw['api_key_test'] ?? '') : ($raw['api_key'] ?? '')),
            'customer_id'     => (string)($raw['customer_id'] ?? ''),
            'sender_it4em_id' => (int)($raw['sender_it4em_id'] ?? 0),
        ];
    }

    private static function baseUrl(): string
    {
        return rtrim(config('parcelable.DPD_USE_TEST_ENV') ? config('parcelable.DPD_GEOAPI_BASE_TEST') : config('parcelable.DPD_GEOAPI_BASE'), '/');
    }

    private static function http(array $account): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders([
            'x-api-key'    => $account['api_key'],
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ])->timeout(120);
    }

    private static function formatHttpError(string $context, \Illuminate\Http\Client\Response $response): string
    {
        $body = $response->json();
        if (is_array($body)) {
            $message = (string)($body['message'] ?? 'Unknown error');
            $details = $body['description'] ?? null;
            $detailsText = is_null($details) ? '' : ' | details: ' . json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $code = isset($body['code']) ? '[' . $body['code'] . '] ' : '';

            return $context . ': HTTP ' . $response->status() . ' — ' . $code . $message . $detailsText;
        }

        return $context . ': HTTP ' . $response->status() . ' — ' . Str::limit($response->body(), 2000, '…');
    }
}
