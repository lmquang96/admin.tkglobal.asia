<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Carbon\Carbon;
use App\Models\Click;
use App\Models\Conversion;
use App\Models\Config;
use App\Models\User;
use App\Models\LinkHistory;
use App\Models\Profile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Services\Postback\PostbackEventService;

class UploadOrderJob implements ShouldQueue
{
  use Queueable;

  protected string $mid;
  protected array $data;

  const USD_RATE = 22500;
  const KLOOK_ID = 1;
  const VAT_RATE = 1.1;

  /**
   * Create a new job instance.
   */
  public function __construct(string $mid, array $data)
  {
    $this->mid = $mid;
    $this->data = $data;
  }

  /**
   * Execute the job.
   */
  public function handle()
  {
    $mid = $this->mid;
    $data = $this->data;
    $upsertData = $updateData = [];
    $cid = 1;

    foreach ($data as $sheet) {
      if (in_array($mid, ['tripcom', 'tripcomhk', 'tripcomnew'])) {

        $upsertData = self::getTripcomUpsertData($sheet);
        $cidInfo = $upsertData['cidInfo'];

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
        $cid = 2;
      } elseif ($mid == 'klook') {

        $ads = Config::query()
          ->where('name', 'klook_ads')
          ->pluck('value')
          ->first();

        if (empty($ads)) {
          return true;
        }

        $ads = json_decode($ads, true);

        $upsertData = self::getKlookUpsertData($sheet, $mid, $ads);

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
      } elseif ($mid == 'klookhk') {

        $ads = Config::query()
          ->where('name', 'klookhk_ads')
          ->pluck('value')
          ->first();
        if (empty($ads)) {
          return true;
        }

        $ads = json_decode($ads, true);

        $upsertData = self::getKlookUpsertData($sheet, $mid, $ads);

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
      } elseif ($mid == 'kkday') {
        $cid = 16;
        $upsertData = self::getKkdayUpsertData($sheet, $mid);

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
      } elseif ($mid == 'partnerize') {
        $upsertData = self::getPartnerizeUpsertData($sheet, $mid);

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
      } elseif ($mid == 'getyourguide') {
        $upsertData = self::getGetyourguideUpsertData($sheet);

        $updateData = $upsertData['update'] ?? [];
        $upsertData = $upsertData['insert'];
      }

      $postbackEventService = app(PostbackEventService::class);
      $currency = 'vnd';

      foreach ($upsertData as $item) {
        try {
          DB::transaction(function () use (
            $item,
            $currency,
            $postbackEventService
          ) {

            $attributes = [
              'campaign_id' => $item['campaign_id'],
              'order_code' => $item['order_code'],
              'product_code' => $item['product_code'],
            ];

            $conversion = Conversion::query()
              ->where($attributes)
              ->lockForUpdate()
              ->first();

            // Bỏ qua conversion đã tồn tại
            if ($conversion) {
              return;
            }

            $conversion = new Conversion();

            $conversion->forceFill($item);

            $conversion->save();

            $commission = bcmul(
              (string) $conversion->commission_pub,
              (string) $conversion->quantity,
              2
            );

            $postbackEventService->handle(
              conversion: $conversion,
              original: [],
              currency: $currency,
              commission: $commission
            );

          }, 3);

        } catch (\Throwable $e) {

          Log::error('Failed to create conversion', [
            'campaign_id' => $item['campaign_id'] ?? null,
            'order_code' => $item['order_code'] ?? null,
            'product_code' => $item['product_code'] ?? null,
            'error' => $e->getMessage(),
          ]);

          continue;
        }
      }

      // try {
      //   foreach ($chunks as $batch) {
      //     Conversion::insertOrIgnore($batch);
      //   }

      //   foreach ($updateData as $item) {
      //     Conversion::query()
      //       ->where('campaign_id', $item['campaign_id'])
      //       ->where('order_time', $item['order_time'])
      //       ->where('order_code', $item['order_code'])
      //       ->where('product_code', $item['product_code'])
      //       ->update([
      //         'status' => $item['status'],
      //         'updated_at' => Carbon::now()
      //       ]);
      //   }

      //   Conversion::removeDup(
      //     $cid,
      //     Carbon::now()->subDays(120)->format('Y-m-d'),
      //     Carbon::now()->format('Y-m-d')
      //   );
      // } catch (\Exception $e) {
      //   \Log::error("--------------");
      //   \Log::error($e->getMessage());
      //   \Log::error("--------------");
      // }
    }
  }

  public function getTripcomUpsertData($sheet)
  {
    $upsertData = [];
    $pubRate = 0.85;
    $sysRate = 0.15;
    $cidInfo = [];

    foreach ($sheet as $key => $row) {
      // if ($key == 0 || $key == 1 || $key == 2) continue;
      $subid = $row['tripsub1'];
      // $subid = 'd1106aded1763c2a2c67170857227d1613b620a8';

      $clickData = Click::where('code', $subid)->first();

      if (empty($clickData)) {
        $subid = 'd1106aded1763c2a2c67170857227d1613b620a8';
        $clickData = Click::where('code', $subid)->first();
      }

      $userId = $clickData->linkHistory->user_id;
      $clickId = $clickData->id;
      $campaginId = $clickData->linkHistory->campaign_id;

      if ($campaginId == 31) {
        $pubRate = 0.8;
        $sysRate = 0.2;
      }

      $dataKey = 'insert';
      $time = Carbon::parse(trim($row['date_gmt8']))->subHour();
      $orderCode = trim($row['booking_id']);
      $productCode = $row['site_id'];
      $quantity = 1;

      $productType = trim($row['product_type']);
      $departureCity = trim($row['departure_city']);
      $departureCountry = trim($row['departure_country']);
      $arrivalCity = trim($row['arrival_city']);
      $arrivalCountry = trim($row['arrival_country']);
      $fromInfo = $departureCity . ", " . $departureCountry;
      $toInfo = $arrivalCity . ", " . $arrivalCountry;
      // $originalSales = floatval(str_replace(",", ".", substr(trim($row['amount']), 1)));
      $originalSales = floatval(str_replace(",", ".", trim($row['amount'])));

      $originalSales = $this->setCustomTripcomSale($originalSales, $productType, $departureCountry, $arrivalCountry);

      $accountType = Profile::where('user_id', $userId)->pluck('account_type')->first();

      $foreignVAT = $this->getForeignVAT($accountType);
      $saleVAT = $this->getSaleVAT($accountType);

      // dd($originalSales);

      $sales = ($originalSales * self::USD_RATE) / self::VAT_RATE;
      // $productName = self::getTripcomProductName($productType, $fromInfo, $toInfo);

      $productName = $productType;

      $sumCom = self::tripcomComissionRate($productType, $departureCountry, $arrivalCountry, $sales);
      $commissionPub = $sumCom * $pubRate;
      $commissionSys = $sumCom * $sysRate;
      $status = 'Pending';
      if (trim($row['booking_status']) == 'Successful') {
        // $status = 'Approved';
      } elseif (trim($row['booking_status']) == 'Canceled') {
        $dataKey = 'update';
        $status = 'Cancelled';
        $sales = abs($sales);
        $commissionPub = abs($commissionPub);
        $commissionSys = abs($commissionSys);
      }

      $upsertData[$dataKey][] = [
        'code' => sha1(time() + $key),
        'order_code' => $orderCode,
        'order_time' => $time,
        'unit_price' => $sales,
        'quantity' => $quantity,
        'commission_pub' => $commissionPub,
        'commission_sys' => $commissionSys,
        'status' => $status,
        'product_code' => $productCode,
        'product_name' => $productName,
        'campaign_id' => $campaginId,
        'click_id' => $clickId,
        'user_id' => $userId,
        // 'user_id' => 8,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'sub1' => $clickData->linkHistory->sub1,
        'sub2' => $clickData->linkHistory->sub2,
        'sub3' => $clickData->linkHistory->sub3,
        'sub4' => $clickData->linkHistory->sub4,
        'click_time' => $clickData->created_at
      ];

      $cidInfo[$clickId] = $clickData;
    }

    $upsertData['cidInfo'] = $cidInfo;

    return $upsertData;
  }

  public function tripcomComissionRate($type, $from, $to, $sales)
  {
    $rate = 0;

    switch ($type) {
      case 'Hotels':
        // $rate = 5 / 100;
        $rate = 7 / 100;
        break;

      case 'Trains':
        $rate = 2 / 100;
        break;

      case 'Flights':
        $rate = 0.8 / 100;

        if ($from == 'China' && $to == 'China') {
          $rate = 1;
          $sales = 0.6 * self::USD_RATE;
        }
        break;

      case 'Flight + Hotel':
        $rate = 2.5 / 100;
        break;

      case 'Tours & Tickets':
        $rate = 4 / 100;
        break;

      case 'Airport Transfers':
        $rate = 5 / 100;
        break;

      case 'Car Rentals':
        $rate = 5 / 100;
        break;

      default:
        # code...
        break;
    }

    return $sales * $rate;
  }

  public function getTripcomProductName($type, $from, $to)
  {
    $name = '';

    switch ($type) {
      case 'Hotels':
        $name = 'Hotel in ' . $from;
        break;

      case 'Trains':
        $name = 'Train from ' . $from . ' to ' . $to;
        break;

      case 'Flights':
        $name = 'Flight from ' . $from . ' to ' . $to;
        break;

      case 'Flight + Hotel':
        $name = 'Flight & Hotel from ' . $from . ' to ' . $to;
        break;

      case 'Tours & Tickets':
        $name = 'Tours & Tickets in ' . $from;
        break;

      case 'Airport Transfers':
        $name = 'Airport Transfer in ' . $from;
        break;

      case 'Car Rentals':
        $name = 'Car Rentals in ' . $from;
        break;

      default:
        # code...
        break;
    }

    return $name;
  }

  public function getKlookUpsertData($sheet, $mid, $ads)
  {
    $upsertData = [];
    $pubRate = 0.7;
    $sysRate = 0.3;


    foreach ($sheet as $key => $row) {
      if ($row['order_id'] != '2686995879') {
        continue;
      }
      $adid = ($row['adid'] && strlen($row['adid']) >= 6 && isset($ads[$row['adid']])) ? $ads[$row['adid']] : '';

      if (!empty($adid)) {
        $subid = $adid['sub1'];
        $affiliate_id = 'KT20250005';
        if (!empty($subid) && strlen($subid) == 10) {
          $affiliate_id = $subid;
        }
        $sub1 = $ads[$row['adid']]['sub2'];
        $sub2 = $ads[$row['adid']]['sub3'];
      } else {
        // continue;
        $affiliate_id = 'TK20250012';
        $sub1 = $sub2 = null;
      }

      $userId = User::query()
        ->whereHas('profile', function ($query) use ($affiliate_id) {
          $query->where('affiliate_id', $affiliate_id);
        })
        ->pluck('id')->first();
      $campaginId = self::KLOOK_ID;
      $linkHistoryId = null;

      if ($mid == 'klookhk') {
        $pubRate = 0.8;
        $sysRate = 0.2;
        $campaginId = 32;
      }

      $existLink = LinkHistory::where('sub1', $sub1)
        ->where('sub2', $sub2)
        ->where('user_id', $userId)
        ->where('campaign_id', $campaginId)
        ->first();

      if (!$existLink) {
        $link = new LinkHistory();
        $link->code = sha1(time() + $key);
        $link->sub1 = $sub1;
        $link->sub2 = $sub2;
        $link->user_id = $userId;
        $link->campaign_id = $campaginId;

        try {
          $link->save();
          $linkHistoryId = $link->id;
        } catch (\Exception $e) {
          \Log::error("--------------");
          \Log::error($e->getMessage());
          \Log::error("--------------");
        }
      } else {
        $linkHistoryId = $existLink->id;
      }

      $clickId = null;
      $click = new Click();

      $click->code = sha1(time() + $key);
      $click->link_history_id = $linkHistoryId;

      try {
        $click->save();
        $clickId = $click->id;
      } catch (\Exception $e) {
        \Log::error("--------------");
        \Log::error($e->getMessage());
        \Log::error("--------------");
      }

      $dataKey = 'insert';
      $time = Carbon::parse(trim($row['action_date']) . ' ' . trim($row['action_time']));
      $orderCode = trim($row['order_id']);
      $productCode = trim($row['ticket_id']) . "_" . trim($row['booking_number']);
      $quantity = 1;

      $sales = 0;
      $salesAmount = trim($row['sales_amount']);
      $salesObject = explode(" ", $salesAmount);

      if (count($salesObject) == 2) {
        $sales = (self::convertCurrency($salesObject)) / self::VAT_RATE;
      } else {
        continue;
      }
      $productName = str_replace("'", "''", trim($row['activity_name']));
      $sumCom = 0;
      $comAmount = trim($row['commission_amount']);
      $comObject = explode(" ", $comAmount);
      if (count($comObject) == 2) {
        $sumCom = (self::convertCurrency($comObject)) / self::VAT_RATE;
      } else {
        continue;
      }
      $commissionPub = $sumCom * $pubRate;
      $commissionSys = $sumCom * $sysRate;
      $status = 'Pending';
      // if ($row['action'] == 'Refund') {
      //   $dataKey = 'update';
      //   $status = 'Cancelled';
      //   $sales = abs($sales);
      //   $commissionPub = abs($commissionPub);
      //   $commissionSys = abs($commissionSys);
      // }

      $upsertData[$dataKey][] = [
        'code' => sha1(time() + $key),
        'order_code' => $orderCode,
        'order_time' => $time,
        'unit_price' => $sales,
        'quantity' => $quantity,
        'commission_pub' => $commissionPub,
        'commission_sys' => $commissionSys,
        'status' => $status,
        'product_code' => $productCode,
        'product_name' => $productName,
        'campaign_id' => $campaginId,
        'click_id' => $clickId,
        'user_id' => $userId,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now()
      ];
    }

    return $upsertData;
  }

  public function convertCurrency($currency)
  {
    $rate = 0;

    switch ($currency[0]) {
      case 'TWD':
        $rate = 742.5;
        break;

      case 'HKD':
        $rate = 3000;
        break;

      case 'USD':
        $rate = 22500;
        break;

      case 'CAD':
        $rate = 16200;
        break;

      case 'PHP':
        $rate = 393.75;
        break;

      case 'CNY':
        $rate = 3105;
        break;

      case 'MYR':
        $rate = 5962.5;
        break;

      case 'AUD':
        $rate = 14175;
        break;

      case 'EUR':
        $rate = 25200;
        break;

      case 'JPY':
        $rate = 148.5;
        break;

      case 'GBP':
        $rate = 29250;
        break;

      case 'NZD':
        $rate = 13050;
        break;

      case 'IDR':
        $rate = 1.3725;
        break;

      case 'INR':
        $rate = 261;
        break;

      case 'SGD':
        $rate = 17100;
        break;

      case 'KRW':
        $rate = 15.75;
        break;

      case 'TRY':
        $rate = 569.25;
        break;

      case 'SEK':
        $rate = 2250;
        break;

      case 'ILS':
        $rate = 6075;
        break;

      case 'AED':
        $rate = 6124.5;
        break;

      case 'CHF':
        $rate = 27000;
        break;

      case 'MXN':
        $rate = 1147.5;
        break;

      case 'THB':
        $rate = 675;
        break;

      case 'ZAR':
        $rate = 1215;
        break;

      case 'NOK':
        $rate = 2137.5;
        break;

      case 'VND':
        $rate = 1;
        break;

      default:
        $rate = -1;
        break;
    }

    return floatval($currency[1] * $rate);
  }

  public function getKkdayUpsertData($sheet)
  {
    $upsertData = [];
    $pubRate = 0.8;
    $sysRate = 0.2;

    foreach ($sheet as $key => $row) {
      $subid = $row['sourceparam2'];
      $subid1 = $row['sourceparam3'] ?? null;

      if (empty($subid)) {
        continue;
      }
      // $subid = 'd1106aded1763c2a2c67170857227d1613b620a8';

      $clickData = Click::where('code', $subid)->first();

      if (empty($clickData)) {
        // $subid = 'd1106aded1763c2a2c67170857227d1613b620a8';
        // $clickData = Click::where('code', $subid)->first();
        continue;
      }

      $userId = $clickData->linkHistory->user_id;
      $clickId = $clickData->id;
      $campaginId = $clickData->linkHistory->campaign_id;

      if (!empty($subid1) && $clickData->linkHistory) {
        $clickData->linkHistory->update([
          'sub1' => $subid1,
        ]);
      }

      $dataKey = 'insert';
      $time = Carbon::parse(trim($row['crtdt']))->addHours(7);
      $orderCode = trim($row['ordermid']);
      $productCode = $row['prodoid'];
      $quantity = 1;

      $originalSales = floatval(str_replace(",", ".", trim($row['pricetotal'])));

      $accountType = Profile::where('user_id', $userId)->pluck('account_type')->first();

      $foreignVAT = $this->getForeignVAT($accountType);
      $saleVAT = $this->getSaleVAT($accountType);

      $sales = ($originalSales * self::USD_RATE) / self::VAT_RATE;
      $productName = trim($row['prodname']);

      $sumCom = (floatval(str_replace(",", ".", trim($row['commission_amount']))));
      $commissionPub = ($sumCom * self::USD_RATE * $pubRate) / self::VAT_RATE;
      $commissionSys = ($sumCom * self::USD_RATE * $sysRate) / self::VAT_RATE;
      $status = 'Pending';
      if (trim($row['orderstatus']) == 'BACK') {
        // $status = 'Approved';
      } elseif (trim($row['orderstatus']) == 'CX') {
        $dataKey = 'update';
        $status = 'Cancelled';
        $sales = abs($sales);
        $commissionPub = abs($commissionPub);
        $commissionSys = abs($commissionSys);
      }

      $upsertData[$dataKey][] = [
        'code' => sha1(time() + $key),
        'order_code' => $orderCode,
        'order_time' => $time,
        'unit_price' => $sales,
        'quantity' => $quantity,
        'commission_pub' => $commissionPub,
        'commission_sys' => $commissionSys,
        'status' => $status,
        'product_code' => $productCode,
        'product_name' => $productName,
        'campaign_id' => $campaginId,
        'click_id' => $clickId,
        'user_id' => $userId,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'sub1' => $clickData->linkHistory->sub1,
        'sub2' => $clickData->linkHistory->sub2,
        'sub3' => $clickData->linkHistory->sub3,
        'sub4' => $clickData->linkHistory->sub4,
        'click_time' => $clickData->created_at
      ];
    }

    return $upsertData;
  }

  public function getPartnerizeUpsertData($sheet)
  {
    $upsertData = [];
    $pubRate = 0.7;
    $sysRate = 0.3;

    foreach ($sheet as $key => $row) {
      $subid = $row['publisher_reference'];

      if (empty($subid)) {
        continue;
      }

      $clickData = Click::where('code', $subid)->first();

      if (empty($clickData)) {
        continue;
      }

      $userId = $clickData->linkHistory->user_id;
      $clickId = $clickData->id;
      $campaginId = $clickData->linkHistory->campaign_id;

      $dataKey = 'insert';
      $time = Carbon::parse(trim($row['conversion_date_time']));
      $orderCode = $row['conversion_id'];
      $productCode = $row['conversion_item_id'];
      $quantity = $row['quantity'];

      $originalSales = floatval($row['item_value']);

      $sales = ($originalSales * self::USD_RATE) / self::VAT_RATE;
      $productName = trim($row['category']);

      $sumCom = (floatval($row['item_publisher_commission'])) / self::VAT_RATE;
      $commissionPub = $sumCom * self::USD_RATE * $pubRate;
      $commissionSys = $sumCom * self::USD_RATE * $sysRate;
      $status = 'Pending';
      if (trim($row['item_status']) == 'approved') {
        $status = 'Approved';
      } elseif (trim($row['item_status']) == 'rejected') {
        $dataKey = 'update';
        $status = 'Cancelled';
        $sales = abs($sales);
        $commissionPub = abs($commissionPub);
        $commissionSys = abs($commissionSys);
      }

      $upsertData[$dataKey][] = [
        'code' => sha1(time() + $key),
        'order_code' => $orderCode,
        'order_time' => $time,
        'unit_price' => $sales,
        'quantity' => $quantity,
        'commission_pub' => $commissionPub,
        'commission_sys' => $commissionSys,
        'status' => $status,
        'product_code' => $productCode,
        'product_name' => $productName,
        'campaign_id' => $campaginId,
        'click_id' => $clickId,
        'user_id' => $userId,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now()
      ];
    }

    return $upsertData;
  }

  public function getGetyourguideUpsertData(array $sheet)
  {
    $upsertData = [];
    $pubRate = 0.7;
    $sysRate = 0.3;

    foreach ($sheet as $key => $row) {
      $subid = $row['campaign'];

      if (empty($subid)) {
        continue;
      }

      $clickData = Click::where('code', $subid)->first();

      if (empty($clickData)) {
        continue;
      }

      $userId = $clickData->linkHistory->user_id;
      $clickId = $clickData->id;
      $campaginId = $clickData->linkHistory->campaign_id;

      $dataKey = 'insert';
      $time = Carbon::parse(trim($row['booking_date']));
      $orderCode = $row['booking_reference'];
      $productCode = $row['booking_reference'];
      $quantity = 1;

      $sales = 0;
      $productName = trim($row['activity']);
      $sumCom = (floatval($row['potential_income'])) / self::VAT_RATE;
      $commissionPub = $sumCom * self::USD_RATE * $pubRate;
      $commissionSys = $sumCom * self::USD_RATE * $sysRate;
      $status = 'Pending';

      $upsertData[$dataKey][] = [
        'code' => sha1(time() + $key),
        'order_code' => $orderCode,
        'order_time' => $time,
        'unit_price' => $sales,
        'quantity' => $quantity,
        'commission_pub' => $commissionPub,
        'commission_sys' => $commissionSys,
        'status' => $status,
        'product_code' => $productCode,
        'product_name' => $productName,
        'campaign_id' => $campaginId,
        'click_id' => $clickId,
        'user_id' => $userId,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now()
      ];
    }
    return $upsertData;
  }

  private function getForeignVAT($type) {
    $rate = 1;
    switch ($type) {
      case 'domestic_individual':
        $rate = 1;
        break;

      case 'individual_business':
        $rate = 1;
        break;

      case 'domestic_company':
        $rate = 1;
        break;

      case 'foreign_individual':
        $rate = 1.1;
        break;

      case 'foreign_company':
        $rate = 1.1;
        break;
      
      default:
        # code...
        break;
    }

    return $rate;
  }

  private function getSaleVAT($type) {
    $rate = 1;
    switch ($type) {
      case 'domestic_individual':
        $rate = 1;
        break;

      case 'individual_business':
        $rate = 1;
        break;

      case 'domestic_company':
        $rate = 1;
        break;

      case 'foreign_individual':
        $rate = self::VAT_RATE;
        break;

      case 'foreign_company':
        $rate = self::VAT_RATE;
        break;
      
      default:
        # code...
        break;
    }

    return $rate;
  }

  private function setCustomTripcomSale($sale, $type, $from, $to) {
    $finalSale = $sale;
    switch ($type) {
      case 'Hotels':
        $finalSale = $sale * 5 / 7;
        break;

      case 'Flights':
        $finalSale = $sale * 5 / 8;

        if ($from == 'China' && $to == 'China') {
          $finalSale = 0.6;
        }
        break;

      case 'Flight + Hotel':
        $finalSale = $sale * 4 / 5;
        break;

      default:
        # code...
        break;
    }

    return $finalSale;
  }

  private function callUserPostback($item, $cidInfo)
  {
    switch ($item['user_id']) {
      case 66:
        $subid = $cidInfo[$item['click_id']]->linkHistory->sub1 ?? '';
        $payout = $item['commission_pub']/26000;
        $url = 'https://blnciaga.com/1e52a83/postback';

        $queryArray = [
          'subid' => $subid,
          'payout' => $payout,
          'status' => 'lead'
        ];

        $response = Http::connectTimeout(15)
        ->timeout(30)
        ->retry(2, 3000, function ($exception) {
        return $exception instanceof
          \Illuminate\Http\Client\ConnectionException
          && str_contains(
            $exception->getMessage(),
            'Resolving timed out'
          );
        })
        ->get($url, $queryArray);

        Log::info('===============');
        Log::info('Request:' . $url . '?' . http_build_query($queryArray));
        Log::info('Response: ' . $response->json());
        Log::info('===============');

        sleep(1);

        break;

      default:
        # code...
        break;
    }
  }
}
