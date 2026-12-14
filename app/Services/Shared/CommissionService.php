<?php

namespace App\Services\Shared;

use Illuminate\Support\Facades\Log;

class CommissionService
{
  const USD_VND_RATE = 22500;
  const VAT_RATE = 1.08;
  
  public function getForeignVAT($type) {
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

  public function getSaleVAT($type) {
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