<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Services\ConvertQuoteToOrder;

class QuoteToOrderController extends Controller
{
    public function store(
        Quote $quote,
        ConvertQuoteToOrder $service
    ) {
        $order = $service->execute($quote);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Ordine creato correttamente.');
    }
}
