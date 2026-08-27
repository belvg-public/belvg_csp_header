<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Service;

use Belvg\CspHeader\Repository\CandidateRepository;
use Belvg\CspHeader\Repository\CspRuleRepository;
use Belvg\CspHeader\Repository\ViolationRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspApprovalHandler
{
    private CspPolicyEngine $engine;
    private UriNormalizer $normalizer;
    private CspRuleRepository $ruleRepository;
    private ViolationRepository $violationRepository;
    private CandidateRepository $candidateRepository;

    public function __construct(
        CspPolicyEngine $engine,
        UriNormalizer $normalizer,
        CspRuleRepository $ruleRepository,
        ViolationRepository $violationRepository,
        CandidateRepository $candidateRepository
    ) {
        $this->engine = $engine;
        $this->normalizer = $normalizer;
        $this->ruleRepository = $ruleRepository;
        $this->violationRepository = $violationRepository;
        $this->candidateRepository = $candidateRepository;
    }

    /**
     * Approves a raw violation directly.
     *
     * @throws \Exception
     */
    public function approveViolation(int $violationId): string
    {
        $violation = $this->violationRepository->findById($violationId);

        if (!$violation) {
            throw new \Exception('Violation not found.');
        }

        $rawUri = $violation['blocked_uri'];
        $finalValue = $this->normalizer->normalize($rawUri);

        $this->ruleRepository->insert($violation['directive'], $finalValue, 'manual');
        $this->candidateRepository->updateStatusByDirectiveValue($violation['directive'], $finalValue, 'approved');
        $this->violationRepository->deleteByDirectiveAndBlockedUri($violation['directive'], $rawUri);

        $this->engine->clearCache();

        return $finalValue;
    }

    /**
     * Approves a candidate and cleans up matching violations.
     *
     * @throws \Exception
     */
    public function approveCandidate(int $candidateId): void
    {
        $candidate = $this->candidateRepository->findById($candidateId);

        if (!$candidate) {
            throw new \Exception('Candidate not found.');
        }

        $this->ruleRepository->insert($candidate['directive'], $candidate['value'], 'candidate');
        $this->candidateRepository->updateStatus($candidateId, 'approved');

        $this->cleanupViolations($candidate['directive'], $candidate['value']);
        $this->engine->clearCache();
    }

    private function cleanupViolations(string $directive, string $candidateValue): void
    {
        $violations = $this->violationRepository->findByDirective($directive);

        if (empty($violations)) {
            return;
        }

        $idsToDelete = [];
        foreach ($violations as $v) {
            $normalizedValue = $this->normalizer->normalize($v['blocked_uri']);

            if ($normalizedValue === $candidateValue
                || ($candidateValue === 'data:' && strpos($v['blocked_uri'], 'data:') === 0)
                || ($candidateValue === 'blob:' && strpos($v['blocked_uri'], 'blob:') === 0)
            ) {
                $idsToDelete[] = (int) $v['id'];
            }
        }

        $this->violationRepository->deleteByIds($idsToDelete);
    }
}
