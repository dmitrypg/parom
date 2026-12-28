<?php

namespace App\Controller;

use App\Entity\SiteDocument;
use App\Service\SettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SiteController extends AbstractController
{
    #[Route('/', methods: 'GET')]
    #[Route('/login', methods: 'GET')]
    #[Route('/tickets/{number}/{action<move|cancel>}', defaults: ['number' => null, 'action' => null], methods: 'GET')]
    #[Route('/admin', methods: 'GET')]
    public function index(SettingsProvider $settings): Response
    {
        return $this->render('index.html.twig', ['settings' => $settings->get()]);
    }

    #[Route('/staff', methods: 'GET')]
    public function staff(): Response
    {
        return $this->redirectToRoute('staff_easyadmin');
    }

    /** The version is in the address only to bypass the browser cache. */
    #[Route('/documents/{position<\d+>}/{version<\d+>}.pdf', methods: 'GET')]
    public function document(int $position, EntityManagerInterface $em): Response
    {
        $content = $em->find(SiteDocument::class, $position)?->content ?? throw $this->createNotFoundException();

        return new Response(\is_resource($content) ? stream_get_contents($content) : $content, headers: ['Content-Type' => 'application/pdf']);
    }
}
