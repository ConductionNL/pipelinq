<?php

/**
 * Stand-ins for filinq's signing events, shaped as filinq declares them
 * (lib/Event/DocumentSigningRequestedEvent.php, SigningConcludedEvent.php,
 * SigningProvenance.php), for the unit tests of pipelinq's quote signing.
 * Declared only when filinq itself is not on the autoloader.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Fixtures
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Event;

use OCP\EventDispatcher\Event;

if (class_exists(SigningProvenance::class) === false) {
	/**
	 * Stand-in for filinq's provenance envelope.
	 */
	class SigningProvenance {
		/**
		 * Constructor.
		 *
		 * @param string      $sourceApp         The app that asked.
		 * @param string|null $subjectRegister   The subject's register.
		 * @param string|null $subjectSchema     The subject's schema.
		 * @param string|null $subjectId         The subject.
		 * @param string      $externalReference The caller's reference.
		 * @param string      $correlationId     A correlation id.
		 */
		public function __construct(
			public readonly string $sourceApp = '',
			public readonly ?string $subjectRegister = null,
			public readonly ?string $subjectSchema = null,
			public readonly ?string $subjectId = null,
			public readonly string $externalReference = '',
			public readonly string $correlationId = '',
		) {
		}//end __construct()
	}//end class
}

if (class_exists(DocumentSigningRequestedEvent::class) === false) {
	/**
	 * Stand-in for filinq's request event.
	 */
	class DocumentSigningRequestedEvent extends Event {
		/**
		 * The request id a listener set.
		 *
		 * @var string|null
		 */
		private ?string $signingRequestId = null;

		/**
		 * Whether a listener took it.
		 *
		 * @var boolean
		 */
		private bool $handled = false;

		/**
		 * Constructor.
		 *
		 * @param SigningProvenance $provenance        Who asks, for what.
		 * @param string            $subjectLabel      The document's name.
		 * @param string            $documentReference The file id.
		 * @param array             $signers           Who signs.
		 * @param string            $signatureLevel    The level.
		 */
		public function __construct(
			public readonly SigningProvenance $provenance,
			public readonly string $subjectLabel = '',
			public readonly string $documentReference = '',
			public readonly array $signers = [],
			public readonly string $signatureLevel = 'SES',
		) {
			parent::__construct();
		}//end __construct()

		/**
		 * @return string|null
		 */
		public function getSigningRequestId(): ?string {
			return $this->signingRequestId;
		}//end getSigningRequestId()

		/**
		 * @param string $signingRequestId The id.
		 *
		 * @return void
		 */
		public function setSigningRequestId(string $signingRequestId): void {
			$this->signingRequestId = $signingRequestId;
		}//end setSigningRequestId()

		/**
		 * @return boolean
		 */
		public function isHandled(): bool {
			return $this->handled;
		}//end isHandled()

		/**
		 * @param boolean $handled Whether it was taken.
		 *
		 * @return void
		 */
		public function setHandled(bool $handled): void {
			$this->handled = $handled;
		}//end setHandled()
	}//end class
}

if (class_exists(SigningConcludedEvent::class) === false) {
	/**
	 * Stand-in for filinq's conclusion event.
	 */
	class SigningConcludedEvent extends Event {
		/**
		 * Constructor.
		 *
		 * @param string            $signingRequestId  The request.
		 * @param string            $status            The outcome.
		 * @param string|null       $signedDocumentRef The signed copy.
		 * @param array             $signers           The signer record ids.
		 * @param string|null       $signedAt          When.
		 * @param SigningProvenance $provenance        Who asked, for what.
		 */
		public function __construct(
			private readonly string $signingRequestId,
			private readonly string $status,
			private readonly ?string $signedDocumentRef,
			private readonly array $signers,
			private readonly ?string $signedAt,
			private readonly SigningProvenance $provenance,
		) {
			parent::__construct();
		}//end __construct()

		/**
		 * @return string
		 */
		public function getSigningRequestId(): string {
			return $this->signingRequestId;
		}//end getSigningRequestId()

		/**
		 * @return string
		 */
		public function getStatus(): string {
			return $this->status;
		}//end getStatus()

		/**
		 * @return string|null
		 */
		public function getSignedDocumentRef(): ?string {
			return $this->signedDocumentRef;
		}//end getSignedDocumentRef()

		/**
		 * @return array
		 */
		public function getSigners(): array {
			return $this->signers;
		}//end getSigners()

		/**
		 * @return string|null
		 */
		public function getSignedAt(): ?string {
			return $this->signedAt;
		}//end getSignedAt()

		/**
		 * @return string
		 */
		public function getSourceApp(): string {
			return $this->provenance->sourceApp;
		}//end getSourceApp()

		/**
		 * @return string|null
		 */
		public function getSubjectSchema(): ?string {
			return $this->provenance->subjectSchema;
		}//end getSubjectSchema()

		/**
		 * @return string|null
		 */
		public function getSubjectId(): ?string {
			return $this->provenance->subjectId;
		}//end getSubjectId()
	}//end class
}
