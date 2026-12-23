<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Certificate;
use App\Entity\Contract;
use App\Entity\GeneratedDocument;
use App\Entity\HistoryDownload;
use App\Repository\DocumentRepository;
use App\Service\DocxConverterInterface;
use App\Service\DOCXNamingService;
use App\Service\DownloadableInterface;
use App\Service\RenderService;
use Doctrine\ORM\EntityManagerInterface;
use Mnvx\Lowrapper\Format;
use Mnvx\Lowrapper\LowrapperException;
use Sonata\AdminBundle\Controller\CRUDController as SonataCRUDController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * @method \App\Entity\User getUser()
 */
final class CRUDController extends SonataCRUDController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DocumentRepository $documentRepository,
        private readonly RenderService $renderService,
        private readonly DOCXNamingService $namingService,
        private readonly DocxConverterInterface $docxConverter,
    ) {}

    /**
     * @throws LowrapperException
     * @throws LoaderError
     * @throws SyntaxError
     * @throws RuntimeError
     */
    public function downloadAction(Request $request): Response
    {
        // The same checks as the standard show action: a missing object is a 404,
        // and only users who may see the document may download it
        $object = $this->assertObjectExists($request, true);
        \assert($object !== null);
        $this->checkParentChildAssociation($request, $object);
        $this->admin->checkAccess('show', $object);

        if (!($object instanceof DownloadableInterface)) {
            throw new \InvalidArgumentException(DownloadableInterface::class.' expected, '.$object::class.' given');
        }

        $html = '';
        switch (true) {
            case $object instanceof Certificate:
                if ($request->get('document')) {
                    // Only a document of this client may go into the certificate:
                    // the choice is saved on the certificate below
                    $document = $this->documentRepository->find($request->get('document'));
                    if ($document === null || $document->getClient()?->getId() !== $object->getClient()?->getId()) {
                        throw $this->createNotFoundException(\sprintf('unable to find the document with id : %s for this client', $request->get('document')));
                    }
                    $object->setDocument($document);
                }
                if ($request->get('city')) {
                    $object->setCity($request->get('city'));
                }
                $client = $object->getClient();
                $this->entityManager->initializeObject($client);
                $html = $this->renderService->renderCertificate($object, $client) ?? '';

                $historyDownload = new HistoryDownload();
                $historyDownload->setUser($this->getUser());
                $historyDownload->setClient($client);
                $historyDownload->setCertificateType($object->getType());
                $historyDownload->setDate(new \DateTimeImmutable());

                $this->entityManager->persist($historyDownload);
                $this->entityManager->flush();
                break;

            case $object instanceof GeneratedDocument:
                $html = $this->renderService->renderGeneratedDocument($object);
                break;

            case $object instanceof Contract:
                $client = $object->getClient();
                $this->entityManager->initializeObject($client);
                $html = $this->renderService->renderContract($object, $client, $this->getUser());
                break;
        }

        $data = $this->docxConverter->convert($html);
        $filename = $this->namingService->createName($object, Format::TEXT_DOCX);

        return new Response($data, Response::HTTP_OK, [
            'Content-Type' => 'application/doc',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function redirectTo(Request $request, object $object): RedirectResponse
    {
        if ($request->get('isModal')) {
            return new RedirectResponse($request->get('url'));
        }

        if ($request->get('btn_update_and_show') !== null) {
            $url = $this->admin->generateUrl('show', ['id' => $object->getId()]);

            return new RedirectResponse($url);
        }

        return parent::redirectTo($request, $object);
    }
}
