<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\MembershipRepository;
use App\Repositories\OfferingRepository;
use App\Services\ApplicationContextService;
use App\Services\TenantAuthorizationService;
use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Money\TzsMoney;
use App\Support\Security\SessionManager;
use App\Support\View;

final class CatalogController
{
    private SessionManager $sessions;
    private View $view;
    private OfferingRepository $offerings;
    private TenantAuthorizationService $authorization;
    private ApplicationContextService $businessContext;

    public function __construct()
    {
        $this->sessions = new SessionManager('/');
        $this->sessions->start();
        $this->view = new View(dirname(__DIR__, 2) . '/resources/views');
        $this->offerings = new OfferingRepository();
        $this->authorization = new TenantAuthorizationService(
            new MembershipRepository()
        );
        $this->businessContext = new ApplicationContextService(
            $this->sessions,
            $this->authorization
        );
    }

    public function index(Request $request, array $parameters = []): Response
    {
        $context = $this->businessContext->requireCurrentBusiness(
            'OFFERINGS_VIEW'
        );
        $items = $this->offerings->list(
            $context['business_id'],
            (string) $request->query('search')
        );

        return Response::html($this->view->render('catalog/index', [
            'title' => 'Catalog',
            'csrfToken' => (new \App\Middleware\CsrfMiddleware($this->sessions))->token(),
            'items' => $items,
            'search' => (string) $request->query('search'),
            'appContext' => $context,
        ]));
    }

    public function store(Request $request, array $parameters = []): Response
    {
        $context = $this->businessContext->requireCurrentBusiness(
            'OFFERINGS_MANAGE'
        );
        $body = $request->body();
        $offeringType = (string) ($body['offering_type'] ?? '');
        $name = trim((string) ($body['offering_name'] ?? ''));

        if (!in_array($offeringType, ['PRODUCT', 'SERVICE'], true)
            || $name === '') {
            throw new HttpException(422, 'Valid offering type and name are required.');
        }

        try {
            $price = TzsMoney::toMinorUnits(
                (string) ($body['default_unit_price'] ?? '')
            );
            $costInput = trim((string) ($body['unit_cost'] ?? ''));
            $cost = $costInput === ''
                ? null
                : TzsMoney::toMinorUnits($costInput);
        } catch (\InvalidArgumentException $exception) {
            throw new HttpException(422, $exception->getMessage());
        }

        $this->offerings->create($context['business_id'], [
            'category_id' => null,
            'offering_type' => $offeringType,
            'offering_name' => $name,
            'sku' => trim((string) ($body['sku'] ?? '')) ?: null,
            'description' => trim((string) ($body['description'] ?? '')) ?: null,
            'default_unit_price' => TzsMoney::formatMinorUnits($price),
            'unit_cost' => $cost === null
                ? null
                : TzsMoney::formatMinorUnits($cost),
        ]);

        return Response::redirect('/catalog', 303);
    }
}
