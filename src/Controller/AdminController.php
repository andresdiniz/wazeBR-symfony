<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminController extends AbstractController
{
    #[Route('/admin/overview', name: 'admin_overview', methods: ['GET'])]
    #[IsGranted('ROLE_ACCOUNT_ADMIN')]
    #[IsGranted('ROLE_PARTNER_ADMIN')]
    public function index(): Response
    {
        return $this->redirectToRoute('admin_users_index');
    }
}
