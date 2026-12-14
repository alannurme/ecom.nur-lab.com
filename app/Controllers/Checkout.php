<?php

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\SettingModel;

class Checkout extends BaseController
{
    protected $session;
    protected $db;

    public function __construct()
    {
        $this->session = \Config\Services::session();
        $this->db = \Config\Database::connect();
    }

    public function index()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $cart = $this->session->get('cart') ?? [];
        if (empty($cart)) {
            return redirect()->to(base_url('cart'))->with('error', 'Your cart is empty.');
        }

        $total = 0;
        foreach ($cart as $item) {
            $total += max(0, (float) ($item['price'] ?? 0)) * max(1, (int) ($item['qty'] ?? 1));
        }

        $shippingCost = (float) $settingModel->getSetting('flat_rate_shipping_cost', 60.00);

        $data = [
            'site_name'       => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories'      => $categoryModel->getMainCategories(12),
            'cart'            => $cart,
            'total'           => $total,
            'shipping_cost'   => $shippingCost,
            'cod_active'      => (int)$settingModel->getSetting('cash_on_delivery', 1),
            'piprapay_active' => (int)$settingModel->getSetting('piprapay', 1),
            'piprapay_title'  => $settingModel->getSetting('piprapay_display_title', 'PipraPay / Online Payment')
        ];

        return view('frontend/checkout', $data);
    }

    public function process()
    {
        $cart = $this->session->get('cart') ?? [];
        if (empty($cart)) {
            return redirect()->to(base_url('cart'))->with('error', 'Your cart is empty.');
        }

        $name = trim((string) $this->request->getPost('name'));
        $email = trim((string) $this->request->getPost('email'));
        $phone = trim((string) $this->request->getPost('phone'));
        $address = trim((string) $this->request->getPost('address'));
        $paymentMethod = trim((string) ($this->request->getPost('payment_option') ?? 'cash_on_delivery'));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $address === '') {
            return redirect()->back()->withInput()->with('error', 'Please fill in all required shipping fields accurately.');
        }

        $settingModel = new SettingModel();
        $codActive = (int) $settingModel->getSetting('cash_on_delivery', 1);
        $piprapayActive = (int) $settingModel->getSetting('piprapay', 1);

        $allowedMethods = [];
        if ($codActive === 1) $allowedMethods[] = 'cash_on_delivery';
        if ($piprapayActive === 1) $allowedMethods[] = 'online_payment';

        if (!in_array($paymentMethod, $allowedMethods, true)) {
            return redirect()->back()->withInput()->with('error', 'Selected payment method is not available.');
        }

        $productModel = new \App\Models\ProductModel();
        $lineItems = [];
        $subtotal = 0.0;
        $shippingType = (string) $settingModel->getSetting('shipping_type', 'flat_rate');
        $shipping = $shippingType === 'flat_rate'
            ? (float) $settingModel->getSetting('flat_rate_shipping_cost', 60.00)
            : 0.0;

        $this->db->transStart();

        foreach ($cart as $cartKey => $item) {
            $productId = (int) ($item['id'] ?? $cartKey);
            $qty = max(1, (int) ($item['qty'] ?? 1));

            $product = $this->db->table('products')
                ->where('id', $productId)
                ->where('published', 1)
                ->get()
                ->getRowArray();

            if (!$product) {
                $this->db->transRollback();
                return redirect()->to(base_url('cart'))->with('error', 'One of the products in your cart is no longer available.');
            }

            if ((int) $product['current_stock'] < $qty) {
                $this->db->transRollback();
                return redirect()->to(base_url('cart'))->with('error', 'Insufficient stock for ' . esc($product['name']) . '.');
            }

            $unitPrice = $productModel->calculateFinalPrice($product);
            $itemShipping = $shippingType === 'product_wise' ? (float) ($product['shipping_cost'] ?? 0) : 0.0;
            if ($shippingType === 'product_wise') {
                $shipping += $itemShipping;
            }

            $subtotal += $unitPrice * $qty;
            $lineItems[] = [
                'product' => $product,
                'qty' => $qty,
                'price' => $unitPrice,
                'shipping_cost' => $itemShipping,
            ];
        }

        $grandTotal = $subtotal + $shipping;
        $orderCode = date('Ymd-His') . rand(10, 99);
        $sessionUser = $this->session->get('user');
        $userId = (int) ($sessionUser['id'] ?? 0);
        $primarySellerId = (int) ($lineItems[0]['product']['user_id'] ?? 1);

        // Save order to database
        $orderData = [
            'user_id' => $userId,
            'guest_id' => $userId > 0 ? null : rand(10000, 99999),
            'seller_id' => $primarySellerId,
            'shipping_type' => $shippingType,
            'shipping_address' => json_encode(['name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address]),
            'delivery_status' => 'pending',
            'payment_type' => $paymentMethod,
            'payment_status' => 'unpaid',
            'grand_total' => $grandTotal,
            'coupon_discount' => 0,
            'code' => $orderCode,
            'date' => strtotime('now'),
            'viewed' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        $this->db->table('orders')->insert($orderData);
        $orderId = $this->db->insertID();

        foreach ($lineItems as $li) {
            $prod = $li['product'];
            $this->db->table('order_details')->insert([
                'order_id' => $orderId,
                'seller_id' => (int) ($prod['user_id'] ?? 1),
                'product_id' => (int) $prod['id'],
                'price' => $li['price'],
                'tax' => 0,
                'shipping_cost' => $li['shipping_cost'],
                'quantity' => $li['qty'],
                'payment_status' => 'unpaid',
                'delivery_status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            $this->db->table('products')
                ->where('id', (int) $prod['id'])
                ->set('current_stock', 'GREATEST(0, current_stock - ' . (int) $li['qty'] . ')', false)
                ->set('num_of_sale', 'num_of_sale + ' . (int) $li['qty'], false)
                ->update();
        }

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            return redirect()->back()->with('error', 'Could not place order. Please try again.');
        }

        // If online payment selected, initiate PipraPay gateway redirect
        if ($paymentMethod === 'online_payment') {
            $pipraPay = new \App\Libraries\PipraPayService();
            $result = $pipraPay->createCheckoutSession([
                'amount'         => $grandTotal,
                'currency'       => 'BDT',
                'customer_name'  => $name,
                'customer_email' => $email,
                'customer_phone' => $phone,
                'metadata'       => ['order_code' => $orderCode],
                'redirect_url'   => base_url('checkout/piprapay-callback?order_code=' . urlencode($orderCode)),
                'cancel_url'     => base_url('checkout'),
                'webhook_url'    => base_url('checkout/piprapay-webhook'),
            ]);

            $this->session->remove('cart');

            if (!empty($result['success']) && !empty($result['payment_url'])) {
                return redirect()->to($result['payment_url']);
            }

            return redirect()->to(base_url('order-success/' . $orderCode))
                ->with('warning', 'Order created, but online payment gateway error: ' . ($result['error'] ?? 'Status remains unpaid.'));
        }

        // Clear cart
        $this->session->remove('cart');

        return redirect()->to(base_url('order-success/' . $orderCode));
    }

    public function piprapayCallback()
    {
        $orderCode = trim((string) $this->request->getGetPost('order_code'));
        $ppId = trim((string) (
            $this->request->getGetPost('pp_id')
            ?? $this->request->getGetPost('transaction_ref')
            ?? $this->request->getGetPost('trx_id')
            ?? $this->request->getGetPost('transaction_id')
            ?? ''
        ));

        if ($orderCode === '' && $ppId === '') {
            return redirect()->to(base_url());
        }

        if ($ppId !== '') {
            $pipraPay = new \App\Libraries\PipraPayService();
            $data = $pipraPay->verifyPayment($ppId);
            if ($orderCode === '' && is_array($data)) {
                $orderCode = trim((string) ($data['metadata']['order_code'] ?? ($data['metadata']['invoiceid'] ?? '')));
            }
            $status = strtolower((string) ($data['status'] ?? ''));
            $paymentStatus = strtolower((string) ($data['payment_status'] ?? ''));
            if (is_array($data) && ($status === 'completed' || $paymentStatus === 'completed' || $paymentStatus === 'paid')) {
                $order = $this->db->table('orders')->where('code', $orderCode)->get()->getRowArray();
                if ($order) {
                    $this->db->table('orders')->where('id', $order['id'])->update([
                        'payment_status' => 'paid',
                        'payment_details' => json_encode($data),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                    $this->db->table('order_details')->where('order_id', $order['id'])->update([
                        'payment_status' => 'paid',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }

        if ($orderCode === '') {
            return redirect()->to(base_url());
        }

        return redirect()->to(base_url('order-success/' . $orderCode));
    }

    public function piprapayWebhook()
    {
        $payload = json_decode((string) $this->request->getBody(), true);
        if (!is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error']);
        }

        $settingModel = new SettingModel();
        $apiKey = trim((string) $settingModel->getSetting('piprapay_api_key', ''));
        $incomingKey = $this->request->getHeaderLine('mhs-piprapay-api-key')
            ?: ($this->request->getHeaderLine('mh-piprapay-api-key')
            ?: $this->request->getHeaderLine('x-api-key'));

        if ($apiKey === '' || !hash_equals($apiKey, $incomingKey)) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'unauthorized']);
        }

        $orderCode = $payload['metadata']['order_code'] ?? ($payload['metadata']['invoiceid'] ?? ($payload['order_code'] ?? ''));
        $status = strtolower((string) ($payload['status'] ?? ''));
        $paymentStatus = strtolower((string) ($payload['payment_status'] ?? ''));
        if ($orderCode !== '' && ($status === 'completed' || $paymentStatus === 'completed' || $paymentStatus === 'paid')) {
            $order = $this->db->table('orders')->where('code', $orderCode)->get()->getRowArray();
            if ($order) {
                $this->db->table('orders')->where('id', $order['id'])->update([
                    'payment_status' => 'paid',
                    'payment_details' => json_encode($payload),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->db->table('order_details')->where('order_id', $order['id'])->update([
                    'payment_status' => 'paid',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        return $this->response->setJSON(['status' => 'ok']);
    }

    public function success($code)
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'order_code' => $code
        ];

        return view('frontend/order_success', $data);
    }
}
