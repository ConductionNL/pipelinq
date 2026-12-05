<?php

/**
 * Pipelinq PortalNewsCommand.
 *
 * `occ pipelinq:portal:news <subjectRef>... --title=... [--text=...]` writes
 * a news message to each resident's portal inbox; portaliq e-mails it only
 * to a resident who switched news on.
 *
 * @category  Command
 * @package   OCA\Pipelinq\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Command;

use OCA\Pipelinq\Kernel\Contracts\PortalNewsNoticeInterface;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Sends news to residents' portal inboxes.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */
class PortalNewsCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param PortalNewsNoticeInterface $notice Writes the news message.
	 */
	public function __construct(
		private readonly PortalNewsNoticeInterface $notice,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command name, arguments and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'pipelinq:portal:news')
			->setDescription('Write news to residents\' portal inboxes; e-mailed only to who switched news on.')
			->addArgument(name: 'subjectRef', mode: InputArgument::REQUIRED | InputArgument::IS_ARRAY, description: 'The residents\' portal subject refs.')
			->addOption(name: 'organisation', mode: InputOption::VALUE_REQUIRED, description: 'The portal organisation that sends it (its slug).')
			->addOption(name: 'title', mode: InputOption::VALUE_REQUIRED, description: 'The news title.')
			->addOption(name: 'text', mode: InputOption::VALUE_REQUIRED, description: 'The news text.', default: '');
	}//end configure()

	/**
	 * Write the message for each resident and report.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 when every message was written.
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$title = (string)($input->getOption('title') ?? '');
		if (trim($title) === '') {
			$output->writeln('<error>Pass --title.</error>');
			return Command::FAILURE;
		}

		$organisation = trim((string)($input->getOption('organisation') ?? ''));
		if ($organisation === '') {
			$output->writeln('<error>Pass --organisation.</error>');
			return Command::FAILURE;
		}

		$failed = 0;
		foreach ((array)$input->getArgument('subjectRef') as $subjectRef) {
			$written = $this->notice->tell(
				subjectRef: (string)$subjectRef,
				title: $title,
				text: (string)$input->getOption('text'),
				organisation: $organisation
			);
			$output->writeln(sprintf('%s %s', ['failed', 'sent'][(int)$written], (string)$subjectRef));
			$failed += (int)($written === false);
		}

		return [Command::SUCCESS, Command::FAILURE][(int)($failed > 0)];
	}//end execute()
}//end class
