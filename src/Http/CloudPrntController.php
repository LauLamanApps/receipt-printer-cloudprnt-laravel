<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobConfirmation;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Server\CloudPrntServer;

final readonly class CloudPrntController
{
    public function __construct(
        private CloudPrntServer $server,
    ) {
    }

    /** POST: a printer reports its status and asks whether there is a job to print. */
    public function poll(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Invalid CloudPRNT poll body'], 400);
        }

        return new JsonResponse($this->server->poll(PollRequest::fromArray($data))->toArray());
    }

    /** GET: a printer downloads the job that was announced in the poll response. */
    public function download(Request $request): Response|JsonResponse
    {
        $job = $this->server->getJob(new JobRequest(
            printerMac: $this->query($request, 'mac') ?? '',
            token: $this->query($request, 'token'),
            type: $this->query($request, 'type'),
            uniqueId: $this->query($request, 'uid'),
        ));

        if ($job === null) {
            return new JsonResponse(['error' => 'No job queued'], 404);
        }

        return new Response($job->payload, 200, ['Content-Type' => $job->mediaType]);
    }

    /** DELETE: a printer reports whether the job it downloaded was printed. */
    public function confirm(Request $request): JsonResponse
    {
        $this->server->confirmJob(new JobConfirmation(
            printerMac: $this->query($request, 'mac') ?? '',
            token: $this->query($request, 'token'),
            code: rawurldecode($this->query($request, 'code') ?? '200 OK'),
            uniqueId: $this->query($request, 'uid'),
        ));

        return new JsonResponse([]);
    }

    private function query(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return \is_string($value) ? $value : null;
    }
}
