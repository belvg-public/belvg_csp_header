<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Command;

use Belvg\CspHeader\Repository\ViolationRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Prunes old CSP violation logs. Point a daily system cron at it:
 *   php bin/console belvg:csp:cleanup
 *
 * Only belvg_csp_violation (raw logs) is touched — approved rules and
 * candidates (audit history) are never removed.
 */
#[AsCommand(
    name: 'belvg:csp:cleanup',
    description: 'Prune CSP violation logs older than the configured retention period.'
)]
class CleanupViolationsCommand extends Command
{
    private const DEFAULT_RETENTION_DAYS = 30;

    private ViolationRepository $violationRepository;
    private ConfigurationInterface $configuration;

    public function __construct(ViolationRepository $violationRepository, ConfigurationInterface $configuration)
    {
        parent::__construct();
        $this->violationRepository = $violationRepository;
        $this->configuration = $configuration;
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                null,
                InputOption::VALUE_REQUIRED,
                'Retention period in days (overrides the BELVG_CSP_RETENTION_DAYS setting).'
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Report how many logs would be removed, without deleting anything.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = $this->resolveDays($input->getOption('days'));

        if ($days < 1) {
            $io->warning('Retention cleanup is disabled (retention < 1 day). Nothing to do.');

            return Command::SUCCESS;
        }

        if ($input->getOption('dry-run')) {
            $count = $this->violationRepository->countOlderThan($days);
            $io->note(sprintf('[dry-run] %d violation log(s) older than %d day(s) would be deleted.', $count, $days));

            return Command::SUCCESS;
        }

        $deleted = $this->violationRepository->deleteOlderThan($days);
        $io->success(sprintf('Deleted %d violation log(s) older than %d day(s).', $deleted, $days));

        return Command::SUCCESS;
    }

    /**
     * @param mixed $option the raw --days option value
     */
    private function resolveDays($option): int
    {
        if ($option !== null && is_numeric($option)) {
            return (int) $option;
        }

        $configured = $this->configuration->get('BELVG_CSP_RETENTION_DAYS');

        return is_numeric($configured) ? (int) $configured : self::DEFAULT_RETENTION_DAYS;
    }
}
