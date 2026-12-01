<?php

namespace App\Services\Report;

use App\Models\Conversion;
use App\Models\Click;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReportService
{
  const DEFAULT_SUB_DAYS = 7;

  public function getOrdersQueryBuilderObject($request)
  {
    try {
      if (!$request->date) {
        if (!$request->paid_at) {
          $request->merge(['date' => Carbon::now()->subDays(self::DEFAULT_SUB_DAYS)->format('Y-m-d') . " - " . Carbon::now()->format('Y-m-d')]);
        } else {
          $request->merge(['date' => Carbon::parse($request->paid_at.'-01')->subMonths(12)->format('Y-m-d') . " - " . Carbon::parse($request->paid_at.'-31')->format('Y-m-d')]);
        }
      }

      if ($request->group == 'campaign_id') {
        $request->merge(['keyword' => $request->groupValue]);
      }

      $hasCampaignFilter = $request->anyFilled([
        'keyword',
        'by_business',
      ]);

      $hasProfileFilter = $request->filled('affiliate_id');

      $hasSubFilter = $request->anyFilled([
        'sub1',
        'sub2',
        'sub3',
        'sub4',
      ]);

      $query = Conversion::query()
      ->when($hasProfileFilter, function ($q) {
        $q->join(
          'profiles',
          'profiles.user_id',
          '=',
          'conversions.user_id'
        );
      })
      ->when($hasCampaignFilter, function ($q) {
        $q->join(
          'campaigns',
          'campaigns.id',
          '=',
          'conversions.campaign_id'
        );
      })
      ->when($hasSubFilter, function ($q) {
        $q->join(
          'clicks',
          'clicks.id',
          '=',
          'conversions.click_id'
        )->join(
          'link_histories',
          'link_histories.id',
          '=',
          'clicks.link_history_id'
        );
      })
      ->when($request->filled('date'), function ($q) use ($request) {
        $dateArray = explode(' - ', $request->date);

        $q->whereBetween('conversions.order_time', [
          $dateArray[0] . ' 00:00:00',
          $dateArray[1] . ' 23:59:59',
        ]);
      })
      ->when($request->filled('keyword'), function ($q) use ($request) {
        $keyword = $request->keyword;

        $q->where(
          'campaigns.name',
          $request->ex ? '=' : 'like',
          $request->ex ? $keyword : "%{$keyword}%"
        );
      })
      ->when($request->filled('status'), function ($q) use ($request) {
        if ($request->status == 'Paid') {
          $q->where('conversions.status', 'Approved')
            ->whereNotNull('conversions.paid_at');
        } else {
          $q->where('conversions.status', $request->status);
        }
      })
      ->when($request->filled('by_business'), function ($q) use ($request) {
        $geo = $request->by_business == 'TKFUNNEL'
          ? 'hk'
          : 'vn';

        $q->where('campaigns.geo', $geo);
      })
      ->when($request->filled('paid_at'), function ($q) use ($request) {
        $q->where(
          'conversions.paid_at',
          'like',
          $request->paid_at . '%'
        );
      })
      ->when($request->filled('affiliate_id'), function ($q) use ($request) {
        $q->where(
          'profiles.affiliate_id',
          (string) $request->affiliate_id
        );
      })
      ->when($request->filled('order_code'), function ($q) use ($request) {
        $q->where('conversions.order_code', $request->order_code);
      })
      ->when($request->filled('product_code'), function ($q) use ($request) {
        $q->where('conversions.product_code', $request->product_code);
      })
      ->when($request->filled('product_name'), function ($q) use ($request) {
        $q->where(
          'conversions.product_name',
          'like',
          '%' . $request->product_name . '%'
        );
      });

      foreach (['sub1', 'sub2', 'sub3', 'sub4'] as $field) {
        if ($request->filled($field)) {
          $query->where(
            "link_histories.{$field}",
            'like',
            '%' . $request->input($field) . '%'
          );
        }
      }

      $data = (clone $query)
      ->when(!$hasProfileFilter, function ($q) {
        $q->join(
          'profiles',
          'profiles.user_id',
          '=',
          'conversions.user_id'
        );
      })
      ->when(!$hasCampaignFilter, function ($q) {
        $q->join(
          'campaigns',
          'campaigns.id',
          '=',
          'conversions.campaign_id'
        );
      })
      ->when(!$hasSubFilter, function ($q) {
        $q->join(
          'clicks',
          'clicks.id',
          '=',
          'conversions.click_id'
        )->join(
          'link_histories',
          'link_histories.id',
          '=',
          'clicks.link_history_id'
        );
      })
      ->join(
        'users',
        'users.id',
        '=',
        'conversions.user_id'
      )
      ->select(
        'conversions.code',
        'conversions.order_time',
        'conversions.order_code',
        'conversions.product_code',
        'conversions.product_name',
        'conversions.unit_price',
        'conversions.quantity',
        'conversions.commission_pub',
        'conversions.commission_sys',
        'conversions.status',

        'clicks.created_at as click_time',

        'campaigns.name as campaign',

        'users.name as user_name',
        'users.email as user_email',

        'profiles.affiliate_id',

        'link_histories.sub1',
        'link_histories.sub2',
        'link_histories.sub3',
        'link_histories.sub4'
      );

      return $data;
    } catch (\Throwable $th) {
      Log::error('Lỗi xảy ra khi select user: ' . $th->getMessage());
    }
  }

  public function getPerformanceQueryBuilderObject($request, $group, $groupSelect)
  {
    if (!$request->date) {
      $request->merge(['date' => Carbon::now()->subDays(self::DEFAULT_SUB_DAYS)->format('Y-m-d') . " - " . Carbon::now()->format('Y-m-d')]);
    }
    $data = Conversion::with('campaign')
      ->when($request->date, function ($q, $date) {
        $dateArray = explode(" - ", $date);
        $q->whereBetween('order_time', [$dateArray[0] . ' 00:00:00', $dateArray[1] . ' 23:59:59']);
      })
      ->when($request->keyword, function ($q, $keyword) {
          return $q->whereHas('campaign', function ($query) use ($keyword) {
            $query->where('name', 'like', '%' . $keyword . '%');
          });
        // if ($group == 'campaign_id') {
        //   return $q->whereHas('campaign', function ($query) use ($keyword) {
        //     $query->where('name', 'like', '%' . $keyword . '%');
        //   });
        // } else if ($group == 'user_id') {
        //   return $q->whereHas('user', function ($query) use ($keyword) {
        //     $query->where('name', 'like', '%' . $keyword . '%');
        //   });
        // }
      })
      ->when($request->status, function ($q, $status) {
        if ($status == 'Paid') {
          $q->where('status', 'Approved')
            ->whereNotNull('paid_at');
        } else {
          $q->where('status', $status);
        }
      })
      ->when($request->by_business, function ($q, $by_business) {
        return $q->whereHas('campaign', function ($query) use ($by_business) {
          $geo = $by_business == 'TKFUNNEL' ? 'hk' : 'vn';
          $query->where('geo', $geo);
        });
      })
      ->when($request->paid_at, function ($q, $paid_at) {
        $q->where('paid_at', 'like', $paid_at . '%');
      })
      ->when($request->affiliate_id, function ($q, $affiliate_id) {
        return $q->whereHas('user.profile', function ($query) use ($affiliate_id) {
          $query->where('affiliate_id', $affiliate_id);
        });
      })
      ->selectRaw($groupSelect . ", count(*) cnt, SUM(unit_price) as total_price, SUM(commission_pub) as total_com, SUM(commission_sys) as total_com_sys")
      ->groupBy($group == 'order_time' ? 'date' : $groupSelect);
      // SUM(CASE WHEN status = 'Cancelled' THEN commission_pub ELSE 0 END) as total_com_cancel

    return $data;
  }

  public function getPerformanceClickQueryBuilderObject($request, $group, $groupSelect)
  {
    if (in_array($group, ['user_id'])) {
      $groupSelect = 'link_histories.'.$groupSelect;
    }

    $hasCampaignFilter = $request->anyFilled([
      'keyword',
      'by_business',
    ]);

    $hasProfileFilter = $request->filled('affiliate_id');

    $clicks = Click::query()
      ->join(
        'link_histories',
        'link_histories.id',
        '=',
        'clicks.link_history_id'
      )
      ->when($hasCampaignFilter, function ($q) {
        $q->join(
          'campaigns',
          'campaigns.id',
          '=',
          'link_histories.campaign_id'
        );
      })
      ->when($hasProfileFilter, function ($q) {
        $q->join(
          'profiles',
          'profiles.user_id',
          '=',
          'link_histories.user_id'
        );
      })
      ->when($request->filled('date'), function ($q) use ($request) {
        $dateArray = explode(' - ', $request->date);

        $q->whereBetween('clicks.created_at', [
          $dateArray[0] . ' 00:00:00',
          $dateArray[1] . ' 23:59:59',
        ]);
      })
      ->when($request->filled('keyword'), function ($q) use ($request) {
        $q->where(
          'campaigns.name',
          'like',
          '%' . $request->keyword . '%'
        );
      })
      ->when($request->filled('by_business'), function ($q) use ($request) {
        $geo = $request->by_business == 'TKFUNNEL'
          ? 'hk'
          : 'vn';

        $q->where('campaigns.geo', $geo);
      })
      ->when($request->filled('affiliate_id'), function ($q) use ($request) {
        $q->where(
          'profiles.affiliate_id',
          (string) $request->affiliate_id
        );
      })
      ->where('link_histories.user_id', '!=', 8)
      ->selectRaw($groupSelect . ', COUNT(*) AS cnt')
      ->groupBy($group == 'order_time' ? 'date' : $groupSelect);

    return $clicks;
  }
}
