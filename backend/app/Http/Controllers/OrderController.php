<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Order;
use App\Models\User;
use App\Models\Product;
use Illuminate\Support\Carbon;

class OrderController extends Controller
{
    /**
     * List orders. Admins see all orders (or one user's with ?user_id=),
     * customers only their own.
     *
     * Optional query parameters (all backwards compatible: without them the
     * full list is returned as a plain array, like before):
     *   - from=<ISO 8601>    only orders created at or after this moment
     *                        (the frontend sends the start of the local day)
     *   - status=A,B         only orders with one of these statuses
     *   - per_page=N         paginate (max 100); response becomes
     *                        { data, current_page, last_page, total, ... }
     *   - page=N             page number when per_page is set
     */
    public function index(Request $request)
    {
        Order::releaseExpiredThrottled();

        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->validate([
            'from' => 'nullable|date',
            'status' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);

        $query = Order::with(['reviews', 'user'])->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if ($user->role === 'admin') {
            if ($request->query('user_id')) {
                $query->where('user_id', $request->query('user_id'));
            }
        } else {
            // Customers can only view their own orders
            $query->where('user_id', $user->id);
        }

        if ($request->filled('from')) {
            $from = Carbon::parse($request->query('from'))->setTimezone(config('app.timezone'));
            $query->where('created_at', '>=', $from);
        }

        if ($request->filled('status')) {
            $statuses = array_filter(array_map('trim', explode(',', $request->query('status'))));
            $query->whereIn('status', $statuses);
        }

        if ($request->filled('per_page')) {
            return response()->json($query->paginate((int) $request->query('per_page')));
        }

        return response()->json($query->get());
    }

    /**
     * Whether the logged-in customer still gets the 20% first-order discount.
     * Lets the cart show the same price the backend will charge, without
     * downloading the whole order history.
     */
    public function firstOrderDiscount()
    {
        $user = auth()->user();

        return response()->json([
            'eligible' => Order::isFirstOrderFor($user->id),
            'percent' => 20,
        ]);
    }

    public function show($id)
    {
        $order = Order::find($id);
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        if ($order->user_id) {
            $token = request()->bearerToken();
            $user = $token ? \App\Models\User::where('remember_token', hash('sha256', $token))->first() : null;

            if (!$user || ($user->role !== 'admin' && $user->id != $order->user_id)) {
                return response()->json(['message' => 'Unauthorized to view this order.'], 403);
            }
        }

        return response()->json($order);
    }

    public function store(Request $request)
    {
        $shopStatusSetting = \App\Models\Setting::where('key', 'shop_status')->first();
        $shopStatus = $shopStatusSetting ? $shopStatusSetting->value : 'open';
        if ($shopStatus === 'closed') {
            return response()->json(['message' => 'Ordering is temporarily disabled. The shop is currently closed.'], 403);
        }

        $request->validate([
            'user_id' => 'nullable|integer',
            'total_price' => 'required|integer',
            'items' => 'required|array',
            'fulfillment_type' => 'required|string|in:Dine In,Pickup',
            'table_number' => 'required_if:fulfillment_type,Dine In|nullable|string',
            'guest_name' => 'required_without:user_id|nullable|string'
        ]);

        if ($request->user_id) {
            $token = $request->bearerToken();
            $user = $token ? \App\Models\User::where('remember_token', hash('sha256', $token))->first() : null;

            if (!$user || $user->id != $request->user_id) {
                return response()->json(['message' => 'Unauthorized user_id.'], 403);
            }
        }

        // Validate products, variants and stock, and calculate the subtotal.
        // Prices always come from the database (base price + variant extra),
        // never from the client. The same product can appear on several lines
        // with different variants, so stock is checked against the sum.
        $subtotal = 0;
        $items = [];
        $qtyPerProduct = [];
        $products = [];
        foreach ($request->items as $item) {
            $product = Product::find($item['id'] ?? null);
            if (!$product) {
                return response()->json(['message' => 'Product not found.'], 422);
            }

            $qty = (int) ($item['qty'] ?? $item['quantity'] ?? 1);
            if ($qty < 1) {
                return response()->json(['message' => 'Invalid quantity.'], 422);
            }

            $resolved = $product->resolveVariant(is_array($item['variant'] ?? null) ? $item['variant'] : null);
            if ($resolved === null) {
                return response()->json(['message' => "Invalid variant for '{$product->name}'."], 422);
            }

            $unitPrice = $product->price + $resolved['extra'];
            $subtotal += $unitPrice * $qty;

            $qtyPerProduct[$product->id] = ($qtyPerProduct[$product->id] ?? 0) + $qty;
            $products[$product->id] = $product;

            $items[] = array_merge($item, [
                'id' => $product->id,
                'name' => $product->name,
                'qty' => $qty,
                'base_price' => $product->price,
                'price' => $unitPrice,
                'variant' => $resolved['variant'],
            ]);
        }

        foreach ($qtyPerProduct as $productId => $qty) {
            $product = $products[$productId];
            if ($product->stock < $qty) {
                return response()->json(['message' => "The product '{$product->name}' has insufficient stock. Available: {$product->stock}."], 422);
            }
        }

        // Apply 20% discount if the user is a logged-in member with no previous successful orders
        $discount = 0;
        if ($request->user_id && Order::isFirstOrderFor((int) $request->user_id)) {
            $discount = round($subtotal * 0.20);
        }

        $finalPrice = $subtotal - $discount;

        $order = Order::create([
            'user_id' => $request->user_id,
            'total_price' => $finalPrice,
            'items' => $items,
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'fulfillment_type' => $request->fulfillment_type,
            'table_number' => $request->table_number,
            'guest_name' => $request->guest_name,
        ]);

        // Decrement product stock
        foreach ($qtyPerProduct as $productId => $qty) {
            $products[$productId]->decrement('stock', $qty);
        }

        try {
            $snapToken = $this->createSnapToken($order, Order::UNPAID_EXPIRY_MINUTES);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to generate payment token', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['message' => 'Order created successfully', 'order' => $order, 'snap_token' => $snapToken], 201);
    }

    /**
     * Pay an unpaid order again (e.g. from My Orders) without checking out
     * the cart a second time. Creates a fresh Snap transaction for the same
     * order; the Midtrans order_id gets a new time suffix so it stays unique,
     * and the webhook still finds the order through the "<id>-" prefix.
     * The payment window is whatever is left of the order's
     * UNPAID_EXPIRY_MINUTES, so stock is not held longer than before.
     */
    public function pay(Request $request, $id)
    {
        $order = Order::find($id);
        if (!$order) {
            return response()->json(['message' => 'Order not found or already expired.'], 404);
        }

        // Same rule as show(): an order that belongs to a user can only be
        // paid by that user.
        if ($order->user_id) {
            $token = $request->bearerToken();
            $user = $token ? User::where('remember_token', hash('sha256', $token))->first() : null;

            if (!$user || $user->id != $order->user_id) {
                return response()->json(['message' => 'Unauthorized to pay this order.'], 403);
            }
        }

        if ($order->status !== 'Pending' || !in_array($order->payment_status, ['Unpaid', 'Pending'])) {
            return response()->json(['message' => 'This order can no longer be paid.'], 422);
        }

        $deadline = $order->created_at->copy()->addMinutes(Order::UNPAID_EXPIRY_MINUTES);
        $secondsLeft = now()->diffInSeconds($deadline, false);
        if ($secondsLeft <= 0) {
            Order::releaseExpired();
            return response()->json(['message' => 'The payment time for this order has expired. Please order again.'], 410);
        }

        try {
            $snapToken = $this->createSnapToken($order, max(1, (int) ceil($secondsLeft / 60)));
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to generate payment token', 'error' => $e->getMessage()], 500);
        }

        return response()->json([
            'snap_token' => $snapToken,
            'order' => $order,
            'expires_at' => $deadline->toIso8601String(),
        ]);
    }

    /**
     * Create a Midtrans Snap transaction for the order, save its token on
     * the order and return it.
     */
    private function createSnapToken(Order $order, int $expiryMinutes): string
    {
        \Midtrans\Config::$serverKey = env('MIDTRANS_SERVER_KEY');
        \Midtrans\Config::$isProduction = env('MIDTRANS_IS_PRODUCTION', false);
        \Midtrans\Config::$isSanitized = env('MIDTRANS_IS_SANITIZED', true);
        \Midtrans\Config::$is3ds = env('MIDTRANS_IS_3DS', true);

        $user = $order->user_id ? User::find($order->user_id) : null;

        $params = [
            'transaction_details' => [
                'order_id' => $order->id . '-' . time(),
                'gross_amount' => $order->total_price,
            ],
            'customer_details' => [
                'first_name' => $user ? $user->name : ($order->guest_name ?? 'Guest-' . $order->id),
                'email'      => $user ? $user->email : 'guest@example.com',
            ],
            'expiry' => [
                'start_time' => date("Y-m-d H:i:s O"),
                'unit' => 'minute',
                'duration' => $expiryMinutes
            ]
        ];

        $snapToken = \Midtrans\Snap::getSnapToken($params);
        $order->snap_token = $snapToken;
        $order->save();

        return $snapToken;
    }

    public function handleWebhook(Request $request)
    {
        $serverKey = env('MIDTRANS_SERVER_KEY');
        $hashed = hash("sha512", $request->order_id . $request->status_code . $request->gross_amount . $serverKey);

        if ($hashed == $request->signature_key) {
            // Validate success! Now check status
            $orderIdStr = $request->order_id;
            // order_id is in format 'ID-TIME'. We grab the ID
            $id = explode('-', $orderIdStr)[0];
            $order = Order::find($id);
            
            if ($order) {
                if ($request->transaction_status == 'capture' || $request->transaction_status == 'settlement') {
                    $order->payment_status = 'Paid';
                    if ($order->status == 'Pending') {
                        $order->status = 'Processing';
                    }
                } elseif ($request->transaction_status == 'pending') {
                    if ($order->payment_status !== 'Paid') {
                        $order->payment_status = 'Pending';
                    }
                } elseif ($request->transaction_status == 'deny' || $request->transaction_status == 'expire' || $request->transaction_status == 'cancel') {
                    // A re-paid order can have an older transaction that
                    // expires after the new one was paid: keep it Paid.
                    if ($order->payment_status !== 'Failed' && $order->payment_status !== 'Paid') {
                        $order->payment_status = 'Failed';
                        $order->status = 'Cancelled';
                        
                        // Restore product stock
                        foreach ($order->items as $item) {
                            $product = Product::find($item['id']);
                            if ($product) {
                                $product->increment('stock', $item['qty'] ?? $item['quantity'] ?? 1);
                            }
                        }
                    }
                }
                $order->save();
                return response()->json(['message' => 'success']);
            }
            return response()->json(['message' => 'order not found'], 404);
        }
        return response()->json(['message' => 'invalid signature'], 400);
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::find($id);
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        // Get authentication token and user
        $token = $request->bearerToken();
        $user = $token ? \App\Models\User::where('remember_token', hash('sha256', $token))->first() : null;

        // Determine if current request has Admin privileges
        $isAdmin = $user && $user->role === 'admin';

        if (!$isAdmin) {
            // If NOT admin, the only allowed status transition is to 'Processing' and payment_status to 'Paid'
            // and it MUST be verified with Midtrans API.
            $status = $request->input('status');
            $paymentStatus = $request->input('payment_status');

            if ($status !== 'Processing' || $paymentStatus !== 'Paid') {
                return response()->json(['message' => 'Unauthorized status transition.'], 403);
            }

            // If the order is owned by a user, check if this is indeed the owner
            if ($order->user_id) {
                if (!$user || $user->id != $order->user_id) {
                    return response()->json(['message' => 'Unauthorized.'], 403);
                }
            }

            // Verify with Midtrans
            $midtransOrderId = $request->input('midtrans_order_id');
            if (!$midtransOrderId) {
                return response()->json(['message' => 'Midtrans order ID is required for verification.'], 400);
            }

            try {
                \Midtrans\Config::$serverKey = env('MIDTRANS_SERVER_KEY');
                \Midtrans\Config::$isProduction = env('MIDTRANS_IS_PRODUCTION', false);
                \Midtrans\Config::$isSanitized = env('MIDTRANS_IS_SANITIZED', true);
                \Midtrans\Config::$is3ds = env('MIDTRANS_IS_3DS', true);

                $transaction = \Midtrans\Transaction::status($midtransOrderId);

                // Verify order ID prefix
                $parts = explode('-', $transaction->order_id);
                if ($parts[0] != $order->id) {
                    return response()->json(['message' => 'Invalid Midtrans order ID.'], 422);
                }

                // Verify transaction is settled/captured
                $isPaid = ($transaction->transaction_status == 'capture' || $transaction->transaction_status == 'settlement');
                if (!$isPaid) {
                    return response()->json(['message' => 'Transaction not paid yet according to Midtrans.'], 422);
                }

                // Verify gross amount
                if (round($transaction->gross_amount) != $order->total_price) {
                    return response()->json(['message' => 'Gross amount mismatch.'], 422);
                }

            } catch (\Exception $e) {
                return response()->json(['message' => 'Failed to verify transaction with Midtrans.', 'error' => $e->getMessage()], 500);
            }
        }

        // An order can only be brewed or completed once it is paid. This
        // also covers admins, so an Unpaid order can never become Completed.
        $newStatus = $request->input('status', $order->status);
        $newPaymentStatus = $request->input('payment_status', $order->payment_status);
        if (in_array($newStatus, ['Processing', 'Completed'], true)
            && $newStatus !== $order->status
            && $newPaymentStatus !== 'Paid') {
            return response()->json(['message' => 'Order has not been paid yet.'], 422);
        }

        if ($request->has('status')) {
            $order->status = $request->status;
        }
        if ($request->has('payment_status')) {
            $order->payment_status = $request->payment_status;
        }
        $order->save();
        return response()->json(['message' => 'Status updated successfully']);
    }
}
