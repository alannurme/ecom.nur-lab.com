<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class UploaderAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $user = $session->get('user');
        $seller = $session->get('seller');

        $isAdmin = is_array($user) && !empty($user['id']) && (($user['user_type'] ?? '') === 'admin');
        $isSeller = is_array($seller) && !empty($seller['id']) && in_array($seller['user_type'] ?? '', ['seller', 'admin'], true);

        if ($isAdmin || $isSeller) {
            return null;
        }

        return service('response')
            ->setStatusCode(401)
            ->setJSON(['status' => 'error', 'message' => 'Authentication required.']);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing needed
    }
}
