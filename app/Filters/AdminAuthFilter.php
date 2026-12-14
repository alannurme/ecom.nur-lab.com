<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $pathsToCheck = [
            trim((string) $request->getUri()->getPath(), '/'),
            trim((string) uri_string(), '/'),
        ];
        foreach ($pathsToCheck as $path) {
            if ($path !== '' && preg_match('#(?:^|/)admin/(?:login|login-process|logout)$#i', $path)) {
                return null;
            }
        }

        $session = session();
        $admin = $session->get('admin');

        $isAdmin = is_array($admin)
            && !empty($admin['id'])
            && (($admin['user_type'] ?? '') === 'admin');

        if ($isAdmin) {
            return null;
        }

        if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON(['status' => 'error', 'message' => 'Admin authentication required.']);
        }

        return redirect()->to(base_url('admin/login'))->with('error', 'Please login with an administrator account.');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing needed
    }
}
