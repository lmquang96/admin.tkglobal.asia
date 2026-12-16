<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Imports\ShopeeOrdersImport;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use App\Models\Profile;
use App\Models\Conversion;
use App\Models\Click;

class Utilities extends Controller
{
  const SHOPEE_CAMPAIGN_ID = 40;
  const VAT_RATE = 1.08;

  public function view() {
    return view('content.utilities.index');
  }

  public function shopeeUpload(Request $request) {
    // dd($request->file('file'));
    $array = Excel::toArray(new ShopeeOrdersImport(), $request->file('file'));

    $insertData = [];

    foreach ($array as $sheet) {
      foreach ($sheet as $key => $row) {
        $updateSubId = [];
        $pubRate = 0.8;
        $sysRate = 0.2;

        $clickId = isset($row['sub_id1']) ? $row['sub_id1'] : '';
        $sub1 = isset($row['sub_id2']) ? $row['sub_id2'] : '';
        $sub2 = isset($row['sub_id3']) ? $row['sub_id3'] : '';
        $sub3 = isset($row['sub_id4']) ? $row['sub_id4'] : '';
        $sub4 = isset($row['sub_id5']) ? $row['sub_id5'] : '';

        $clickData = Click::where('code', $clickId)->first();

        if (empty($clickData)) {
          $clickData = Click::where('code', '174e2fc08290a00947988d3bcd7509053c924030')->first();
        }

        if (!empty($sub1)) {
          $updateSubId['sub1'] = $sub1;
        }

        if (!empty($sub2)) {
          $updateSubId['sub2'] = $sub2;
        }

        if (!empty($sub3)) {
          $updateSubId['sub3'] = $sub3;
        }

        if (!empty($sub4)) {
          $updateSubId['sub4'] = $sub4;
        }

        if (count($updateSubId) > 0) {
          $clickData->linkHistory->update($updateSubId);
        }

        $clickData->linkHistory->fresh();

        $userId = $clickData->linkHistory->user_id;
        $clickId = $clickData->id;
        $campaginId = $clickData->linkHistory->campaign_id;

        if (!$userId) {
          continue;
        }
        $orderCode = $row['id_don_hang'];
        $time = Carbon::parse($row['thoi_gian_dat_hang']);
        $sales = $row['giad'];
        $quantity = $row['so_luong'];
        $sumcom = $row['tong_hoa_hong_san_phamd'];
        $status = 'Pending';

        if ($row['trang_thai_dat_hang'] == 'Hoàn thành') {
          $status = 'Approved';
        }

        if ($row['trang_thai_dat_hang'] == 'Đã hủy') {
          $status = 'Cancelled';
        }

        $accountType = Profile::where('user_id', $userId)->pluck('account_type')->first();

        $foreignVAT = $this->getForeignVAT($accountType);
        $saleVAT = $this->getSaleVAT($accountType);

        $commissionPub = $sumcom * $pubRate / (self::VAT_RATE * $foreignVAT);
        $commissionSys = $sumcom * $sysRate / (self::VAT_RATE * $foreignVAT);

        $sales = floatval($sales) / (self::VAT_RATE * $foreignVAT);

        $productCode = $row['item_id'].'_'.$row['id_model'].($row['promotion_id'] ? '_'.$row['promotion_id'] : '');
        $productName = $row['ten_item'].' | '.$row['ten_shop'];

        $insertData[] = [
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
    }

    try {
      foreach ($insertData as $item) {
        // Conversion::insert($item);
        Conversion::upsert(
          [
            $item
          ],
          [
            'campaign_id',
            'order_code',
            'product_code',
          ],
          [
            'unit_price',
            'quantity',
            'commission_pub',
            'commission_sys',
            'updated_at',
            // 'comment',
            'order_time',
            'status'
          ]
        );
      }
      // Conversion::insert($insertData);

      Conversion::removeDup(
        $campaginId,
        Carbon::now()->subDays(120)->format('Y-m-d'),
        Carbon::now()->format('Y-m-d')
      );

      return response()->json([
        'status' => 200,
        'message' => 'succcess'
      ], 200);
    } catch (\Throwable $th) {
      return response()->json([
        'status' => 400,
        'message' => $th
      ], 400);
    }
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
}
