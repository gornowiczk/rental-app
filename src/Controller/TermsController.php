<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TermsController extends AbstractController
{
    #[Route('/regulamin', name: 'app_terms', methods: ['GET'])]
    public function show(): Response
    {
        return $this->render('terms/show.html.twig');
    }
}
