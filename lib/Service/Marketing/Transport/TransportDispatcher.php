<?php

/**
 * Pipelinq TransportDispatcher.
 *
 * Picks the adapter of a transport's kind and sends one rendered mail through it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing\Transport;

use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Service\UnsubscribeMail;
use OCP\Mail\IMailer;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends one rendered mail through the adapter of its transport kind
 * (instance, mailAccount or provider), and turns a kind nobody knows or an
 * adapter that cannot be built into a refused SendResult. Used only by
 * MailTransportService.
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 */
final class TransportDispatcher {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface      $container         The DI container (Mail app, OpenConnector, List-Unsubscribe).
	 * @param IMailer                 $mailer            The instance mailer.
	 * @param ConnectorSourceRegister $connectorRegister Which slug the source register answers to here.
	 * @param LoggerInterface         $logger            The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IMailer $mailer,
		private readonly ConnectorSourceRegister $connectorRegister,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Pick the adapter matching `transport.kind` and send.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return SendResult
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
	 */
	public function send(RenderedMail $mail, array $transport): SendResult {
		$adapter = $this->adapterOrFailure(transport: $transport);
		if ($adapter instanceof SendResult) {
			return $adapter;
		}

		return $adapter->send(mail: $mail);
	}//end send()


	/**
	 * The adapter of the transport, or the failed result that says why there is none.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return TransportInterface|SendResult The adapter, or the refusal.
	 */
	private function adapterOrFailure(array $transport): TransportInterface|SendResult {
		$kind = (string)($transport['kind'] ?? '');
		try {
			$adapter = $this->adapterFor(kind: $kind, transport: $transport);
		} catch (Throwable $e) {
			return $this->constructionFailed(kind: $kind, failure: $e);
		}

		if ($adapter === null) {
			return $this->unknownKind(kind: $kind);
		}

		return $adapter;
	}//end adapterOrFailure()


	/**
	 * The refusal for an adapter that could not be built, logged.
	 *
	 * @param string    $kind    The transport kind.
	 * @param Throwable $failure What went wrong.
	 *
	 * @return SendResult The refusal.
	 */
	private function constructionFailed(string $kind, Throwable $failure): SendResult {
		$this->logger->error(
			'MailTransportService.dispatchToAdapter: adapter construction failed',
			['kind' => $kind, 'exception' => $failure->getMessage()]
		);
		return new SendResult(accepted: false, error: 'adapter-construction-failed');
	}//end constructionFailed()


	/**
	 * The refusal for a transport kind nobody knows, logged.
	 *
	 * @param string $kind The transport kind.
	 *
	 * @return SendResult The refusal.
	 */
	private function unknownKind(string $kind): SendResult {
		$this->logger->error('MailTransportService.dispatchToAdapter: unknown transport kind', ['kind' => $kind]);
		return new SendResult(accepted: false, error: 'unknown-transport-kind');
	}//end unknownKind()


	/**
	 * The adapter of a transport kind, null for a kind nobody knows.
	 *
	 * @param string               $kind      The transport kind.
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return TransportInterface|null The adapter.
	 */
	private function adapterFor(string $kind, array $transport): ?TransportInterface {
		return match ($kind) {
			'instance' => new InstanceMailerTransport(mailer: $this->mailer, logger: $this->logger, unsubscribeMail: $this->unsubscribeMail()),
			'mailAccount' => $this->mailAccountTransport(transport: $transport),
			'provider' => $this->connectorTransport(transport: $transport),
			default => null,
		};
	}//end adapterFor()


	/**
	 * The adapter that sends through a Mail app account.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return MailAccountTransport The adapter.
	 */
	private function mailAccountTransport(array $transport): MailAccountTransport {
		return new MailAccountTransport(
			container: $this->container,
			logger: $this->logger,
			mailAccountRef: (string)($transport['mailAccountRef'] ?? ''),
			mailAccountUserId: (string)($transport['mailAccountUserId'] ?? ''),
		);
	}//end mailAccountTransport()


	/**
	 * The adapter that sends through a connector source.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return ConnectorSourceTransport The adapter.
	 */
	private function connectorTransport(array $transport): ConnectorSourceTransport {
		return new ConnectorSourceTransport(
			container: $this->container,
			logger: $this->logger,
			connectorRegister: $this->connectorRegister,
			connectorSourceId: (string)($transport['connectorSourceId'] ?? ''),
			provider: (string)($transport['provider'] ?? ''),
		);
	}//end connectorTransport()


	/**
	 * The helper that sets List-Unsubscribe through OpenRegister, or null.
	 *
	 * @return UnsubscribeMail|null The helper.
	 */
	private function unsubscribeMail(): ?UnsubscribeMail {
		try {
			$helper = $this->container->get(UnsubscribeMail::class);
		} catch (Throwable $e) {
			return null;
		}

		if ($helper instanceof UnsubscribeMail) {
			return $helper;
		}

		return null;
	}//end unsubscribeMail()
}//end class
