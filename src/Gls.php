<?php

namespace Ondrejsanetrnik\Parcelable;

use App\Models\Entity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Ondrejsanetrnik\Core\CoreResponse;

class Gls
{
    public const STATUS_MAP = [
        'Doručeno'                         => 'Doručena',
        'Delivered To Neighbour'           => 'Doručena',
        'Signed On Paper'                  => 'Doručena',
        'Podepsáno (papír)'                => 'Doručena',
        'Signature After Delivery'         => 'Doručena',
        'Vyzvednutí příjemcem'             => 'Doručena',
        'ParcelShop pickup'                => 'Doručena',
        'Parcelshop pickup'                => 'Doručena',
        'Vyzvednutí v ParcelShopu'         => 'Doručena',
        'Vyzvednuto v ParcelShopu'         => 'Doručena',
        'Vráceno odesílateli'              => 'Vrácena obchodu',
        'returned'                         => 'Vrácena obchodu',
        'Ostatní data přijata'             => 'Čeká na vyzvednutí kurýrem',
        'Data sent'                        => 'Čeká na vyzvednutí kurýrem',
        'COD data přijata'                 => 'Čeká na vyzvednutí kurýrem',
        'P&S/P&R na vyzvednutí'            => 'Čeká na vyzvednutí kurýrem',
        'P&S/P&R vytisknut'                => 'Čeká na vyzvednutí kurýrem',
        'Není balík P&S/P&R'               => 'Čeká na vyzvednutí kurýrem',
        'P&S/P&R - žádný balík k vyzvednutí' => 'Čeká na vyzvednutí kurýrem',
        'P&S/P&R - probíhá vyzvednutí'       => 'Čeká na vyzvednutí kurýrem',
        'Balík není připraven'             => 'Čeká na vyzvednutí kurýrem',
        'Vyzvednuto'                       => 'Přijata k přepravě',
        'Successful pick up'               => 'Přijata k přepravě',
        'Registrace'                       => 'V přepravě',
        'Registrace do přepravy GLS'       => 'V přepravě',
        'APL-Registration'                 => 'V přepravě',
        'Depo vstup'                       => 'V přepravě',
        'Přijato na depo'                  => 'V přepravě',
        'Tranzit na depo'                  => 'V přepravě',
        'Depot Transit'                    => 'V přepravě',
        'Přesměrováno na depo'             => 'V přepravě',
        'HUB Inbound'                      => 'V přepravě',
        'HUB Outbound'                     => 'V přepravě',
        'HUB Storage'                      => 'V přepravě',
        'Příchod na třídicí centrum'       => 'V přepravě',
        'Odesláno z třídicího centra'      => 'V přepravě',
        'Nesprávné PSČ'                    => 'V přepravě',
        'Nesprávné nasměrování na depo'    => 'V přepravě',
        'Chybně směrováno'                 => 'V přepravě',
        'Chybně natříděno'                 => 'V přepravě',
        'Small Parcel'                     => 'V přepravě',
        'Malý balík'                       => 'V přepravě',
        'Milkrun'                          => 'V přepravě',
        'Milkrun small'                    => 'V přepravě',
        'Depo sklad'                       => 'V přepravě',
        'Uskladněno na depu'               => 'V přepravě',
        'Uskladněno na třídicím centru'    => 'V přepravě',
        'Kontrola'                         => 'V přepravě',
        'Dovolená'                         => 'V přepravě',
        'Depot Re-delivery'                => 'V přepravě',
        'Chybné nasortování na depo'       => 'V přepravě',
        'Překročena kapacita trasy'        => 'V přepravě',
        'Not Systemlike Parcel'            => 'V přepravě',
        'Změna adresy doručení'            => 'V přepravě',
        'Změna doručovací adresy'          => 'V přepravě',
        'Damaged'                          => 'V přepravě',
        'Poškozeno'                        => 'V přepravě',
        'Nesprávná adresa'                 => 'V přepravě',
        'Nedostupná adresa'                => 'V přepravě',
        'Nesprávná adresa (neúplná)'       => 'V přepravě',
        'Nesprávná trasa'                  => 'V přepravě',
        'Balík bez aktuálního pohybu'      => 'V přepravě',
        'Rollkarte Check'                  => 'V přepravě',
        'Dle nového požadavku'             => 'V přepravě',
        'Dle požadavku CS'                 => 'V přepravě',
        'Bez údajů'                        => 'V přepravě',
        'Change Of Delivery Address'       => 'V přepravě',
        'Ztracený'                         => 'V přepravě',
        'Příjem zboží zavřený'             => 'V přepravě',
        'RQ Info Normal'                   => 'V přepravě',
        'Oznámení'                         => 'V přepravě',
        'StatusKey_St145'                  => 'V přepravě',
        'Relabelled'                       => 'V přepravě',
        'ParcellBox poškozený'             => 'V přepravě',
        'Pick Up By Consignee'             => 'V přepravě',
        'Technický problém s ParcellBoxem' => 'V přepravě',
        'Nedoručeno do Boxu - plná kapacita' => 'V přepravě',
        'Nedoručeno do Boxu - technická závada' => 'V přepravě',
        'Nedoručeno do Boxu - překročen rozměr pro uložení' => 'V přepravě',
        'Nedoručeno do Boxu - poškozeno balení' => 'V přepravě',
        'Poškozený balík do ParcelShopu'   => 'V přepravě',
        'Problém s doručením do ParcelShopu' => 'V přepravě',
        'Warehouse Error'                  => 'V přepravě',
        'Chyba skladu'                     => 'V přepravě',
        'Na doručení'                      => 'Doručována',
        'Probíhá doručování'               => 'Doručována',
        'Delivery list scan'               => 'Doručována',
        'Pevne urceny den doruceni'        => 'Doručována',
        'Doručení ve zvoleném termínu'     => 'Doručována',
        # End-of-day / route closed between delivery attempts (status code 14).
        'Uzavřeno'                         => 'Doručována',
        'adresát nezastižen - oznámení'    => 'Doručována',
        'Příjemce nezastižen'              => 'Doručována',
        'Nedostatek peněz'                 => 'Doručována',
        'Doručení odloženo'                => 'Doručována',
        'ParcelLocker deposit'             => 'Připravena k vyzvednutí',
        'Doručení do ParcelShopu'          => 'Připravena k vyzvednutí',
        'Uskladněno v ParcelShopu'         => 'Připravena k vyzvednutí',
        'Připraveno v ParcelShopu'         => 'Připravena k vyzvednutí',
        'Připraveno v ParcelBoxu'          => 'Připravena k vyzvednutí',
        'Uskladněno na výdejním místě'     => 'Připravena k vyzvednutí',
        # Locker hold expiry is not a return — the parcel often stays collectible
        # (shop / still in the box). Real returns use ParcelShop return / Zpětné zaslání.
        'ParcelLocker - Reservation expired' => 'Připravena k vyzvednutí',
        'Zaslání do HUB'                     => 'V přepravě',
        'Zpětné zaslání odesílateli'         => 'Na cestě zpátky',
        'Odmítnutí převzetí balíku'          => 'Na cestě zpátky',
        'Odmítnuto'                          => 'Na cestě zpátky',
        'ParcelShop return'                  => 'Na cestě zpátky',
        'Odmítnutí (neobjednaná služba)'     => 'Na cestě zpátky',
        'Vráceno z výdejního místa'          => 'Na cestě zpátky',
        'Vráceno na třídicí centrum'         => 'Na cestě zpátky',
        'Vrácení HUB poškození'              => 'Na cestě zpátky',
        'P&S/P&R vymazán'                    => 'Stornována',
        'P&S/P&R - zrušeno'                  => 'Stornována',
    ];

    # Sticky history flag for ambiguous depot scans after a real return started.
    # Do NOT include forward-routing "Zaslání do HUB" — it also appears on outbound parcels.
    private const RETURN_STATUS_DESCRIPTIONS = [
        'Zpětné zaslání odesílateli',
        'Vráceno odesílateli',
        'ParcelShop return',
        'Odmítnutí převzetí balíku',
        'Odmítnutí (neobjednaná služba)',
        'Odmítnuto',
        'Vráceno z výdejního místa',
        'Vráceno na třídicí centrum',
        'Vrácení HUB poškození',
    ];

    # Only these mapped states get rewritten by the sticky return flag.
    # Leave pickup / out-for-delivery / terminal alone (refusal → redelivery stays correct).
    private const RETURN_STICKY_OVERRIDE_STATUSES = [
        'V přepravě',
        'Přijata k přepravě',
        'Čeká na vyzvednutí kurýrem',
        'Doručena',
    ];

    # MyGLS Appendix G. Code 59 = customer collected at ParcelShop.
    public const STATUS_CODE_MAP = [
        '5'  => 'Doručena',
        '58' => 'Doručena',
        '59' => 'Doručena',
        '92' => 'Doručena',
        '93' => 'Doručena',
        '54' => 'Připravena k vyzvednutí',
        '55' => 'Připravena k vyzvednutí',
        '56' => 'Připravena k vyzvednutí',
        '57' => 'Připravena k vyzvednutí',
        '97' => 'Připravena k vyzvednutí',
    ];

    private const COLLECTED_STICKY_OVERRIDE_STATUSES = [
        'Připravena k vyzvednutí',
        'V přepravě',
        'Doručována',
        'Přijata k přepravě',
    ];

    public const URL = 'https://api.mygls.cz/ParcelService.svc/json/';

    # The shop keeps phones as digits with the dial code, sometimes with "+" or spaces.
    # GLS sends the ParcelShop SMS to this number, so send one format: "+" and digits.
    # A national number (leading 0 or 9 digits or fewer) has no dial code. Send it without "+".
    public static function internationalPhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string)$phone) ?? '';
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);

        if ($digits === '' || str_starts_with($digits, '0') || strlen($digits) <= 9) return $digits;

        return '+' . $digits;
    }

    private static function hashPassword()
    {
        return '[' . implode(',', unpack('C*', hash('sha512', config('parcelable.GLS_PASSWORD'), true))) . ']';
    }

    # --GLS--
    public static function getResponse($url, $method, $request): CoreResponse
    {
        $faultArrays = [
            'GetParcelStatusErrors',
            'PrintLabelsErrorList',
        ];
        $faults = collect();

        $response = new CoreResponse();
        // Service calling:
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_POST, 1);
        curl_setopt($curl, CURLOPT_URL, $url . $method);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 600);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $request);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($request),
        ]);

        $glsResponse = curl_exec($curl);

        # CURL fault
        if ($glsResponse === false) return $response->fail('curl_error:"' . curl_error($curl) . '";curl_errno:' . curl_errno($curl));

        curl_close($curl);

        $glsObject = json_decode($glsResponse);

        if (!is_object($glsObject)) {
            Log::warning('GLS API invalid response', [
                'method'  => $method,
                'empty'   => $glsResponse === '' || $glsResponse === false,
                'preview' => is_string($glsResponse) ? substr($glsResponse, 0, 500) : null,
            ]);

            return $response->fail(
                $glsResponse === '' || $glsResponse === false
                    ? 'GLS API vrátilo prázdnou odpověď.'
                    : 'Neplatná odpověď GLS API.'
            );
        }

        # Compile faults from all endpoints into one collection
        foreach ($faultArrays as $key) {
            $potentialFaults = collect($glsObject->$key ?? []);
            $faults = $faults->merge($potentialFaults);
        }

        if ($faults->count()) {
            $response->fail($faults->implode('ErrorDescription', ', '));
        } else {
            $response->success($glsObject);
        }

        return $response;
    }

    # GLS INHERITED FUNCTION
    public static function printLabels($parcelsJson): CoreResponse
    {
        $request = '{"Username":"' . config('parcelable.GLS_USERNAME') . '","Password":' . self::hashPassword() . ',"ParcelList":' . $parcelsJson . '}';
        $response = self::getResponse(self::URL, 'PrintLabels', $request);

        if ($response->success) {
            if (
                !is_object($response->data)
                || !isset($response->data->Labels, $response->data->PrintLabelsInfoList)
                || !is_array($response->data->Labels)
                || $response->data->Labels === []
                || empty($response->data->PrintLabelsInfoList)
            ) {
                Log::warning('GLS PrintLabels: missing label payload', [
                    'has_data'      => is_object($response->data),
                    'has_labels'    => is_object($response->data) && isset($response->data->Labels),
                    'has_info_list' => is_object($response->data) && isset($response->data->PrintLabelsInfoList),
                    'error_list'    => is_object($response->data) ? ($response->data->PrintLabelsErrorList ?? null) : null,
                ]);

                return $response->fail('GLS nevrátilo štítek zásilky. Zkuste odeslání znovu; pokud problém přetrvá, napište do IT.');
            }

            $pdf = implode(array_map('chr', $response->data->Labels));
            $trackingNumbers = [];

            foreach ($response->data->PrintLabelsInfoList as $protoParcel) {
                $trackingNumber = $protoParcel->ParcelNumber;

                # Add the number to the return array
                $trackingNumbers[] = $trackingNumber;

                # Save the label
                Storage::disk('private')->put('labels/' . $trackingNumber . '.pdf', $pdf);
            }

            $response->setData($trackingNumbers);
        }

        return $response;
    }

    public static function getPrintedLabels(array $ids)
    {
        $request = '{"Username":"' . config('parcelable.GLS_USERNAME') . '","Password":' . self::hashPassword() . ',"ParcelIdList":' . json_encode($ids) . ',"PrintPosition":1,"ShowPrintDialog":0}';
        $response = self::getResponse(self::URL, 'GetPrintedLabels', $request);

        // MAYDO WTF their API doesnt hanlde their own parcel IDs? {"GetPrintedLabelsErrorList":[{"ErrorCode":"1000","ErrorDescription":"There was an error deserializing the object of type GLS.MyGLS.ServiceData.APIDTOs.LabelOperations.GetPrintedLabelsRequest. The value '5007047633' cannot be parsed as the type 'Int32'."}]}
        dd($response);
    }

    /**
     * Generates the JSON string from a given resource
     *
     * @param Entity $entity
     * @param string $type = ''
     * @return string
     */
    public static function generateJson(
        Entity $entity,
        string $type = '',
    ): string {
        $type = $type ?: $entity->default_parcel_type;

        $config = config('parcelable.GLS_CLIENTS')[$entity->eshop];

        if ($entity->payment == 'Dobírka') $cod = str_replace(',', '.', $entity->dueInCurrencyAndCountry);

        # GLS allows COD for each client number and country separately.
        $codClientId = (float)($cod ?? 0) > 0
            ? config('parcelable.GLS_COD_CLIENT_IDS', [])[$entity->country] ?? null
            : null;

        $isClaim = $type == 'claim';

        $serviceList = [];

        if ($entity->gls_packeta || $entity->glsPacketa) {
            $serviceList[] = [
                'Code'         => 'PSD',
                'PSDParameter' => [
                    'StringValue' => $entity->gls_packeta ?? $entity->glsPacketa,
                ],
            ];
        } elseif ($entity->fds_available) {
            $serviceList[] = [
                'Code'         => 'FDS',
                'FDSParameter' => [
                    'Value' => $isClaim ? $config['email'] : $entity->email,
                ],
            ];
        }

        if ($isClaim) $serviceList[] = ['Code' => 'PSS'];

        $parcelArray = [
            'ClientNumber'                                 => $codClientId ?? $config['id'],
            'ClientReference'                              => $entity->id,
            'CODAmount'                                    => $cod ?? 0,
            'CODReference'                                 => $entity->id,
            'Content'                                      => $entity->id . ' ' . $entity->name . ' ' . $entity->phone,
            'Count'                                        => $entity->parcel_count ?: 1,
            $isClaim ? 'PickupAddress' : 'DeliveryAddress' => [
                'City'            => $entity->parcelshop_city ?? $entity->city,
                'ContactEmail'    => $entity->email,
                'ContactName'     => $entity->name,
                'ContactPhone'    => self::internationalPhone($entity->phone),
                'CountryIsoCode'  => $entity->country,
                'HouseNumber'     => '',
                'Name'            => $entity->gls_packet ?? $entity->name,
                'Street'          => $entity->parcelshop_street ?? $entity->street,
                'ZipCode'         => $entity->parcelshop_zip ?? $entity->postal_code,
                'HouseNumberInfo' => '',
            ],
            $isClaim ? 'DeliveryAddress' : 'PickupAddress' => [
                'City'            => 'Liberec',
                'ContactEmail'    => $config['email'],
                'ContactName'     => $config['contactName'],
                'ContactPhone'    => config('parcelable.GLS_PHONE'),
                'CountryIsoCode'  => 'CZ',
                'HouseNumber'     => config('parcelable.GLS_HOUSE_NUMBER'),
                'Name'            => $config['name'],
                'Street'          => config('parcelable.GLS_STREET'),
                'ZipCode'         => '46001',
                'HouseNumberInfo' => config('parcelable.GLS_SENDER_INFO'),
            ],
            'PickupDate'  => '/Date(' . ($entity->pickup_timestamp ?? now()->timestamp) . ')/',
            'ServiceList' => $serviceList,
        ];

        return json_encode([$parcelArray], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Creates a proto parcel object from given entity
     *
     * @param Entity $entity
     * @param string $type = ''
     * @return CoreResponse
     */
    public static function createFrom(
        Entity $entity,
        string $type = ''
    ): CoreResponse {
        $json = self::generateJson($entity, $type);

        # Print Labels function also saves the label to the folder
        $response = self::printLabels($json);

        if ($response->success) {
            # Everything allright
            $protoParcels = [];
            $trackingNumbers = $response->data;

            if (
                count($trackingNumbers) == 1 &&
                $entity->parcel_count > 1
            ) {
                # Tracking numbers are missing - GLS does not send all of the numbers in case of claim. Those are sequential, so we make them up
                foreach (range(1, $entity->parcel_count - 1) as $i) {
                    $trackingNumbers[] = intval($trackingNumbers[0]) + $i;
                }
            }

            foreach ($trackingNumbers as $trackingNumber) {
                $protoParcel = (object)[
                    'id' => $trackingNumber,
                ];
                $protoParcels[] = $protoParcel;
            }

            $response->setData($protoParcels);
        }

        return $response;
    }

    /**
     * Checks the parcel status in GLS API
     *
     * @param int|string $parcelNumber
     * @return CoreResponse
     */
    public static function getParcelStatus(int|string $parcelNumber): CoreResponse
    {
        if (!is_int($parcelNumber)) {
            $parcelNumber = intval(ltrim($parcelNumber, 'Zz'));
        }
        $request = '{"Username":"' . config('parcelable.GLS_USERNAME') . '","Password":' . self::hashPassword() . ',"ParcelNumber":' . $parcelNumber . ',"ReturnPOD":false,"LanguageIsoCode":"CS"}';
        $response = self::getResponse(self::URL, 'GetParcelStatuses', $request);

        if ($response->success) {

            if (!$response->data) {
                Log::channel('separated')->warning('GLS parcel status has empty data!', [
                    'parcelNumber' => $parcelNumber,
                    'response'     => json_encode($response),
                ]);

                return $response->fail('GLS nevrátilo data ke stavu zásilky.');
            }

            $statuses = collect($response->data->ParcelStatusList);

            $currentStatusDescription = (string)($statuses[0]?->StatusDescription ?? '');
            $statusMap = self::STATUS_MAP;

            $isReversePickup = $statuses->where('StatusDescription', 'P&S/P&R na vyzvednutí')->isNotEmpty();
            if ($isReversePickup) {
                # Reverse-pickup parcel: "adresát nezastižen" still means waiting for courier pickup
                $statusMap['adresát nezastižen - oznámení'] = 'Čeká na vyzvednutí kurýrem';
                $statusMap['Příjemce nezastižen'] = 'Čeká na vyzvednutí kurýrem';
            }

            $events = ParcelTrackingEvents::fromGlsStatusList($statuses);
            $statusObject = (object)[
                'raw_status' => $currentStatusDescription !== '' ? $currentStatusDescription : null,
                'events'     => $events,
            ];

            $status = self::resolveMappedStatus($statuses, $statusMap);
            if ($status === null) {
                # Leave status unset so Parcel::updateStatus keeps the previous known value
                self::notifyUnknownStatus($currentStatusDescription, $parcelNumber);
                $response->setData($statusObject);

                return $response;
            }

            # A later shop-storage scan must not hide an earlier ParcelShop collection (code 59).
            if (
                !$isReversePickup
                && self::statusesContainConsigneeCollection($statuses)
                && !self::statusesContainReturn($statuses)
                && in_array($status, self::COLLECTED_STICKY_OVERRIDE_STATUSES, true)
            ) {
                $status = 'Doručena';
            }

            # Sticky return: only for reverse-forward parcels with ambiguous depot/"delivered" scans.
            # Skip reverse-pickup (P&S/P&R) — history always looks like a return.
            if (!$isReversePickup && self::statusesContainReturn($statuses)) {
                if ($status === 'Doručena') {
                    $status = 'Vrácena obchodu';
                } elseif (in_array($status, self::RETURN_STICKY_OVERRIDE_STATUSES, true)) {
                    $status = 'Na cestě zpátky';
                }
            }

            $statusObject->status = $status;

            if ($status === ParcelStoredUntil::PICKUP_STATUS) {
                $storedUntil = ParcelStoredUntil::fromGlsStatusList($statuses);
                if ($storedUntil !== null) {
                    $statusObject->storedUntil = $storedUntil;
                }
            }

            $response->setData($statusObject);
        }

        return $response;
    }

    /**
     * @param \Illuminate\Support\Collection<int, object> $statuses
     * @param array<string, string> $statusMap
     */
    private static function resolveMappedStatus($statuses, array $statusMap): ?string
    {
        $current = $statuses[0] ?? null;
        # GLS sometimes sends a description with a trailing space.
        $description = trim((string)($current?->StatusDescription ?? ''));
        $code = self::normalizeStatusCode($current?->StatusCode ?? '');

        $fromDescription = ($description !== '' && array_key_exists($description, $statusMap))
            ? $statusMap[$description]
            : null;
        $fromCode = ($code !== '' && array_key_exists($code, self::STATUS_CODE_MAP))
            ? self::STATUS_CODE_MAP[$code]
            : null;

        # Code 59 (ParcelShop pickup) beats a leftover "Uskladněno v ParcelShopu" label.
        if ($fromCode === 'Doručena') {
            return 'Doručena';
        }

        return $fromDescription ?? $fromCode;
    }

    public static function normalizeStatusCode(mixed $code): string
    {
        return ltrim((string)$code, '0');
    }

    /**
     * @param \Illuminate\Support\Collection<int, object> $statuses
     */
    private static function statusesContainConsigneeCollection($statuses): bool
    {
        return $statuses->contains(function ($status): bool {
            $description = trim((string)($status->StatusDescription ?? ''));
            $code = self::normalizeStatusCode($status->StatusCode ?? '');

            return (self::STATUS_CODE_MAP[$code] ?? null) === 'Doručena'
                || (self::STATUS_MAP[$description] ?? null) === 'Doručena';
        });
    }

    /**
     * @param \Illuminate\Support\Collection<int, object> $statuses
     */
    private static function statusesContainReturn($statuses): bool
    {
        return $statuses->contains(
            fn($status): bool => in_array(
                (string)($status->StatusDescription ?? ''),
                self::RETURN_STATUS_DESCRIPTIONS,
                true,
            ),
        );
    }

    /**
     * Log every miss. Host app may digest via UnmappedCarrierStatusRecorder.
     */
    protected static function notifyUnknownStatus(string $statusDescription, int|string $parcelNumber): void
    {
        Log::channel('separated')->warning('GLS status not recognized', [
            'status'       => $statusDescription,
            'parcelNumber' => $parcelNumber,
        ]);

        UnmappedCarrierStatusRecorder::record('GLS', $statusDescription, $parcelNumber);
    }

    # Prices and surcharges come from the GLS invoices (config parcelable.GLS_*). GLS bills its own measured weight.
    # CZ ParcelShop goes on the client 53009014 with a different contract: flat price, no fuel and toll surcharge.
    public static function getCostFor(ParcelableContract $parcelable): float
    {
        $weight = $parcelable->weight * config('parcelable.GLS_WEIGHT_MULTIPLIER');
        $isParcelShop = $parcelable->delivery == 'GLS ParcelShop';
        $codCardPayment = $parcelable->price_czk * config('parcelable.GLS_COD_CARD_PAYMENT');

        if ($isParcelShop && $parcelable->country == 'CZ') {
            $codSurcharge = $parcelable->is_cod ? config('parcelable.GLS_PARCELSHOP_CZ_COD_COSTS') + $codCardPayment : 0;

            return round(config('parcelable.GLS_PARCELSHOP_CZ_PRICE') + $codSurcharge, 2);
        }

        $zone = match ($parcelable->country) {
            'CZ' => 0,
            'SK', 'PL' => 1,
            'DE', 'AT', 'HU' => 2,
            'NL', 'LU', 'BE', 'DK', 'HR' => 3,
            'EE', 'LT', 'LV', 'RO', 'SI' => 4,
            'FR', 'BG', 'IT', 'SE' => 5,
            'ES', 'PT' => 6,
            'FI', 'GB', 'IE', 'CH', 'NO', 'UK', 'LI' => 7,
            default => 8, # GR
        };

        $tollSurcharge = $parcelable->country == 'CZ' ? config('parcelable.GLS_TOLL_SURCHARGE_DOMESTIC') : config('parcelable.GLS_TOLL_SURCHARGE_FOREIGN');
        $codCosts = $parcelable->country == 'CZ' ? config('parcelable.GLS_COD_COSTS_DOMESTIC') : config('parcelable.GLS_COD_COSTS_FOREIGN');
        $codSurcharge = $parcelable->is_cod ? $codCosts + $codCardPayment : 0;

        $selectedCountryCosts = collect(config('parcelable.GLS_PRICE_LIST.' . $zone));

        # Take the first cost that is greater than or equal to the weight
        $baseCost = $selectedCountryCosts->first(fn($cost, $weightLimit) => $weight <= $weightLimit) ?? $selectedCountryCosts->last();
        $dieselSurcharge = config('parcelable.GLS_DIESEL_SURCHARGE') * $baseCost;

        # Abroad, GLS gives a discount for ParcelShop delivery. It does not change the fuel surcharge.
        $parcelShopDiscount = $isParcelShop ? config('parcelable.GLS_PARCELSHOP_DISCOUNT') : 0;

        return round($baseCost + $dieselSurcharge - $parcelShopDiscount + max(1, ceil($weight)) * $tollSurcharge + $codSurcharge, 2);
    }
}
