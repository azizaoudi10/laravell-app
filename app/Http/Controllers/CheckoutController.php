<?php

namespace App\Http\Controllers;

use App\Order;
use App\Product;
use App\OrderProduct;
use App\Mail\OrderPlaced;
use App\Exceptions\OutOfStockException;
use App\Exceptions\PaymentFailedException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Http\Requests\CheckoutRequest;
use Gloudemans\Shoppingcart\Facades\Cart;
use Cartalyst\Stripe\Laravel\Facades\Stripe;
use Cartalyst\Stripe\Exception\CardErrorException;

class CheckoutController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (Cart::instance('default')->count() == 0) {
            return redirect()->route('shop.index');
        }

        if (auth()->user() && request()->is('guestCheckout')) {
            return redirect()->route('checkout.index');
        }

        $gateway = new \Braintree\Gateway([
            'environment' => config('services.braintree.environment'),
            'merchantId' => config('services.braintree.merchantId'),
            'publicKey' => config('services.braintree.publicKey'),
            'privateKey' => config('services.braintree.privateKey')
        ]);

        try {
            $paypalToken = $gateway->ClientToken()->generate();
        } catch (\Exception $e) {
            $paypalToken = null;
        }

        return view('checkout')->with([
            'paypalToken' => $paypalToken,
            'discount' => getNumbers()->get('discount'),
            'newSubtotal' => getNumbers()->get('newSubtotal'),
            'newTax' => getNumbers()->get('newTax'),
            'newTotal' => getNumbers()->get('newTotal'),
        ]);
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(CheckoutRequest $request)
    {
        $contents = Cart::content()->map(function ($item) {
            return $item->model->slug.', '.$item->qty;
        })->values()->toJson();

        try {
            // Le paiement vient en dernier : s'il échoue, la commande et le stock sont annulés.
            $order = DB::transaction(function () use ($request, $contents) {
                $this->decreaseQuantities();
                $order = $this->addToOrdersTables($request, null);

                Stripe::charges()->create([
                    'amount' => getNumbers()->get('newTotal') / 100,
                    'currency' => 'CAD',
                    'source' => $request->stripeToken,
                    'description' => 'Order',
                    'receipt_email' => $request->email,
                    'metadata' => [
                        'contents' => $contents,
                        'quantity' => Cart::instance('default')->count(),
                        'discount' => collect(session()->get('coupon'))->toJson(),
                    ],
                ]);

                return $order;
            });
        } catch (OutOfStockException $e) {
            return back()->withErrors($e->getMessage());
        } catch (CardErrorException $e) {
            $this->addToOrdersTables($request, $e->getMessage());
            return back()->withErrors('Error! ' . $e->getMessage());
        }

        return $this->completeOrder($order);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function paypalCheckout(Request $request)
    {
        $gateway = new \Braintree\Gateway([
            'environment' => config('services.braintree.environment'),
            'merchantId' => config('services.braintree.merchantId'),
            'publicKey' => config('services.braintree.publicKey'),
            'privateKey' => config('services.braintree.privateKey')
        ]);

        $nonce = $request->payment_method_nonce;

        try {
            $result = null;
            $order = DB::transaction(function () use ($gateway, $nonce, &$result) {
                $this->decreaseQuantities();
                $order = $this->addToOrdersTablesPaypal(null, null, null);

                $result = $gateway->transaction()->sale([
                    'amount' => round(getNumbers()->get('newTotal') / 100, 2),
                    'paymentMethodNonce' => $nonce,
                    'options' => [
                        'submitForSettlement' => true
                    ]
                ]);

                if (! $result->success) {
                    throw new PaymentFailedException($result->message);
                }

                return $order;
            });
        } catch (OutOfStockException $e) {
            return back()->withErrors($e->getMessage());
        } catch (PaymentFailedException $e) {
            $this->addToOrdersTablesPaypal(null, null, $e->getMessage());
            return back()->withErrors('An error occurred with the message: '.$e->getMessage());
        }

        // Hors transaction : le paiement est fait, la commande ne doit plus pouvoir être annulée.
        $paypal = $result->transaction->paypal;
        $order->update([
            'billing_email' => $paypal['payerEmail'],
            'billing_name' => $paypal['payerFirstName'].' '.$paypal['payerLastName'],
        ]);

        return $this->completeOrder($order);
    }

    protected function completeOrder(Order $order)
    {
        $productIds = Cart::content()->pluck('id');
        Cart::instance('default')->destroy();
        session()->forget('coupon');

        // Le client a payé : un email ou un index de recherche en échec ne doit pas afficher une erreur.
        try {
            Mail::send(new OrderPlaced($order));
            Product::whereKey($productIds)->get()->searchable();
        } catch (\Exception $e) {
            report($e);
        }

        return redirect()->route('confirmation.index')->with('success_message', 'Thank you! Your payment has been successfully accepted!');
    }

    protected function addToOrdersTables($request, $error)
    {
        // Insert into orders table
        $order = Order::create([
            'user_id' => auth()->user() ? auth()->user()->id : null,
            'billing_email' => $request->email,
            'billing_name' => $request->name,
            'billing_address' => $request->address,
            'billing_city' => $request->city,
            'billing_province' => $request->province,
            'billing_postalcode' => $request->postalcode,
            'billing_phone' => $request->phone,
            'billing_name_on_card' => $request->name_on_card,
            'billing_discount' => getNumbers()->get('discount'),
            'billing_discount_code' => getNumbers()->get('code'),
            'billing_subtotal' => getNumbers()->get('newSubtotal'),
            'billing_tax' => getNumbers()->get('newTax'),
            'billing_total' => getNumbers()->get('newTotal'),
            'error' => $error,
        ]);

        // Insert into order_product table
        foreach (Cart::content() as $item) {
            OrderProduct::create([
                'order_id' => $order->id,
                'product_id' => $item->model->id,
                'quantity' => $item->qty,
            ]);
        }

        return $order;
    }

    protected function addToOrdersTablesPaypal($email, $name, $error)
    {
        // Insert into orders table
        $order = Order::create([
            'user_id' => auth()->user() ? auth()->user()->id : null,
            'billing_email' => $email,
            'billing_name' => $name,
            'billing_discount' => getNumbers()->get('discount'),
            'billing_discount_code' => getNumbers()->get('code'),
            'billing_subtotal' => getNumbers()->get('newSubtotal'),
            'billing_tax' => getNumbers()->get('newTax'),
            'billing_total' => getNumbers()->get('newTotal'),
            'error' => $error,
            'payment_gateway' => 'paypal',
        ]);

        // Insert into order_product table
        foreach (Cart::content() as $item) {
            OrderProduct::create([
                'order_id' => $order->id,
                'product_id' => $item->model->id,
                'quantity' => $item->qty,
            ]);
        }

        return $order;
    }

    protected function decreaseQuantities()
    {
        foreach (Cart::content()->sortBy('id') as $item) {
            $updated = Product::whereKey($item->id)
                ->where('quantity', '>=', $item->qty)
                ->decrement('quantity', $item->qty);

            if (! $updated) {
                throw new OutOfStockException('Sorry! One of the items in your cart is no longer available.');
            }
        }
    }
}
