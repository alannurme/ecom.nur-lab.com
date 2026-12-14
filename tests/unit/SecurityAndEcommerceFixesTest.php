<?php

use App\Filters\AdminAuthFilter;
use App\Filters\UploaderAuthFilter;
use App\Models\ProductModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Filters;
use Config\Security;

final class SecurityAndEcommerceFixesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testSecurityFiltersAreEnabled(): void
    {
        $filters = new Filters();

        $this->assertArrayHasKey('csrf', $filters->globals['before']);
        $this->assertArrayHasKey('adminAuth', $filters->filters);
        $this->assertArrayHasKey('uploaderAuth', $filters->filters);

        $security = new Security();
        $this->assertFalse($security->regenerate);
    }

    public function testAdminAuthFilterBlocksGuest(): void
    {
        session()->remove('admin');
        session()->remove('user');
        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNotNull($result);
        $this->assertSame(302, $result->getStatusCode());
    }

    public function testAdminAuthFilterBlocksNonAdminUser(): void
    {
        session()->remove('admin');
        session()->set('user', ['id' => 99, 'user_type' => 'customer', 'name' => 'Test']);
        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNotNull($result);
        $this->assertSame(302, $result->getStatusCode());
        session()->remove('user');
    }

    public function testAdminAuthFilterAllowsAdminUser(): void
    {
        session()->set('admin', ['id' => 1, 'user_type' => 'admin', 'name' => 'Admin']);
        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNull($result);
        session()->remove('admin');
    }

    public function testUploaderAuthFilterBlocksGuest(): void
    {
        session()->remove('admin');
        session()->remove('user');
        session()->remove('seller');
        $filter = new UploaderAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNotNull($result);
        $this->assertSame(401, $result->getStatusCode());
    }

    public function testProductModelCalculateFinalPrice(): void
    {
        $model = new ProductModel();

        $this->assertSame(100.0, $model->calculateFinalPrice([
            'unit_price' => 100,
            'discount' => 0,
            'discount_type' => 'flat',
        ]));

        $this->assertSame(80.0, $model->calculateFinalPrice([
            'unit_price' => 100,
            'discount' => 20,
            'discount_type' => 'percent',
        ]));

        $this->assertSame(0.0, $model->calculateFinalPrice([
            'unit_price' => 50,
            'discount' => 120,
            'discount_type' => 'flat',
        ]));
    }

    public function testSellerControllerHasNoHardcodedBackdoorPassword(): void
    {
        $source = file_get_contents(APPPATH . 'Controllers/Seller.php');
        $this->assertStringNotContainsString("123456", (string) $source);
    }

    public function testFrontendHeaderHasNoAutoAdminFallback(): void
    {
        $source = file_get_contents(APPPATH . 'Views/frontend/layouts/header.php');
        $this->assertStringNotContainsString("where('user_type', 'admin')", (string) $source);
    }

    public function testAdminAuthFilterAllowsLoginRoutesWithoutRedirectLoop(): void
    {
        session()->remove('admin');
        session()->remove('user');

        $loginResult = $this->get('admin/login');
        $loginResult->assertOK();
        $loginResult->assertSee('Admin Panel');

        $adminResult = $this->get('admin');
        $adminResult->assertRedirect();
        $this->assertStringContainsString('admin/login', (string) $adminResult->getRedirectUrl());

        $logoutResult = $this->get('admin/logout');
        $logoutResult->assertRedirect();
        $this->assertStringContainsString('admin/login', (string) $logoutResult->getRedirectUrl());

        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');
        $request->getUri()->setPath('admin/login-process');
        $this->assertNull($filter->before($request));
    }

    public function testBackupPathTraversalIsBlockedAndValidBackupsWork(): void
    {
        $backupDir = WRITEPATH . 'backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }

        $tempBackup = $backupDir . DIRECTORY_SEPARATOR . 'phpunit_test_backup.sql.gz';
        file_put_contents($tempBackup, 'test-backup-data');

        $admin = new \App\Controllers\Admin();
        $ref = new ReflectionMethod($admin, 'resolveBackupFilePath');
        $ref->setAccessible(true);

        $this->assertNull($ref->invoke($admin, '../.env'));
        $this->assertNull($ref->invoke($admin, '..\\..\\index.php'));
        $this->assertNull($ref->invoke($admin, 'shell.php'));
        $this->assertNotNull($ref->invoke($admin, 'phpunit_test_backup.sql.gz'));

        @unlink($tempBackup);
    }

    public function testPipraPayServiceHandlesMissingApiKeyCleanly(): void
    {
        $service = new \App\Libraries\PipraPayService();
        $res = $service->createCheckoutSession([
            'amount'         => 10.00,
            'customer_name'  => 'Test',
            'customer_email' => 'test@example.com',
            'customer_phone' => '01700000000',
        ]);
        $this->assertFalse($res['success']);
        $this->assertNotEmpty($res['error']);

        $svcSource = (string) file_get_contents(APPPATH . 'Libraries/PipraPayService.php');
        $this->assertStringContainsString('MHS-PIPRAPAY-API-KEY:', $svcSource);
        $this->assertStringContainsString('/verify-payment', $svcSource);

        $checkoutSource = (string) file_get_contents(APPPATH . 'Controllers/Checkout.php');
        $this->assertStringContainsString('transaction_ref', $checkoutSource);
        $this->assertStringContainsString('mhs-piprapay-api-key', $checkoutSource);
    }

    public function testRedisCacheIsConfiguredWithSafeFallback(): void
    {
        $cacheConfig = new \Config\Cache();
        $this->assertSame('redis', $cacheConfig->handler);
        $this->assertSame('file', $cacheConfig->backupHandler);
        $this->assertSame('127.0.0.1', $cacheConfig->redis['host']);
        $this->assertSame(6379, $cacheConfig->redis['port']);

        $cache = \Config\Services::cache();
        $this->assertTrue($cache->save('phpunit_redis_check', 'ok', 60));
        $this->assertSame('ok', $cache->get('phpunit_redis_check'));
        $cache->delete('phpunit_redis_check');
    }

    public function testAllControllerClassesAndRoutedMethodsExist(): void
    {
        $routesSource = file_get_contents(APPPATH . 'Config/Routes.php');
        preg_match_all('/[\'"]([A-Za-z0-9_]+)::([A-Za-z0-9_]+)/', (string) $routesSource, $matches, PREG_SET_ORDER);

        $this->assertNotEmpty($matches);
        foreach ($matches as $m) {
            $className = 'App\\Controllers\\' . $m[1];
            $method = $m[2];
            $this->assertTrue(class_exists($className), "Missing controller {$className}");
            $this->assertTrue(method_exists($className, $method), "Missing method {$className}::{$method}");
        }
    }
}
