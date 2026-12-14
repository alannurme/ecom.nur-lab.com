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
        session()->remove('user');
        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNotNull($result);
        $this->assertSame(302, $result->getStatusCode());
    }

    public function testAdminAuthFilterBlocksNonAdminUser(): void
    {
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
        session()->set('user', ['id' => 1, 'user_type' => 'admin', 'name' => 'Admin']);
        $filter = new AdminAuthFilter();
        $request = service('incomingrequest');

        $result = $filter->before($request);
        $this->assertNull($result);
        session()->remove('user');
    }

    public function testUploaderAuthFilterBlocksGuest(): void
    {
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
