<?php

namespace App\Services\Fulfillment;

use App\Support\Decimal;

/**
 * 1受注の在庫引当の結果（004b design.html S4「結果の知らせ」・design_allocation_batch.html「受注ごとの結果」）。
 *
 * 在庫が足りないことは例外ではなく、足りる分だけ引き当てて正常に終わる（D2）。結果は 全部・一部・なし の3つ。
 * 受注が受注確定でない・未引当の行が無いときは「対象外」（applicable = false）で、何も更新していない。
 */
final class AllocationResult
{
    public const ALL = 'allocated';

    public const PARTIAL = 'partial';

    public const NONE = 'none';

    /**
     * @param  array<int, array{line_no: int, unit: string|null, requested: string, allocated: string}>  $lines  対象にした行（行番号の順）
     */
    private function __construct(
        public readonly bool $applicable,
        public readonly array $lines,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @param  array<int, array{line_no: int, unit: string|null, requested: string, allocated: string}>  $lines
     */
    public static function of(array $lines): self
    {
        usort($lines, fn (array $a, array $b) => $a['line_no'] <=> $b['line_no']);

        return new self(true, $lines);
    }

    public static function notApplicable(string $reason): self
    {
        return new self(false, [], $reason);
    }

    /**
     * 全部（allocated）・一部（partial）・なし（none）。
     */
    public function kind(): string
    {
        if ($this->allocatedLineCount() === 0) {
            return self::NONE;
        }

        return $this->shortLines() === [] ? self::ALL : self::PARTIAL;
    }

    /**
     * 1つでも引き当てた行の数。
     */
    public function allocatedLineCount(): int
    {
        return count(array_filter($this->lines, fn (array $line) => bccomp($line['allocated'], '0', 2) > 0));
    }

    /**
     * 引き当てた数の合計。
     */
    public function allocatedTotal(): string
    {
        return array_reduce($this->lines, fn (string $sum, array $line) => bcadd($sum, $line['allocated'], 2), '0.00');
    }

    /**
     * 在庫が足りず未引当が残った行（行番号 => 残りの数・単位）。
     *
     * @return array<int, array{line_no: int, unit: string|null, short: string}>
     */
    public function shortLines(): array
    {
        $short = [];

        foreach ($this->lines as $line) {
            $rest = bcsub($line['requested'], $line['allocated'], 2);

            if (bccomp($rest, '0', 2) > 0) {
                $short[] = ['line_no' => $line['line_no'], 'unit' => $line['unit'], 'short' => $rest];
            }
        }

        return $short;
    }

    /**
     * 受注詳細に出す文（S4 の結果の知らせ）。
     */
    public function message(): string
    {
        return match ($this->kind()) {
            self::ALL => 'すべての行を引き当てました。',
            self::NONE => '在庫が足りず、引き当てられませんでした。',
            self::PARTIAL => sprintf(
                '%d 行を引き当てました。在庫が足りず、%d 行に未引当が残っています（%s）。',
                $this->allocatedLineCount(),
                count($this->shortLines()),
                implode('・', array_map(
                    fn (array $line) => sprintf('行 %d：あと %s%s', $line['line_no'], Decimal::formatQuantity($line['short']), $line['unit'] ?? ''),
                    $this->shortLines()
                ))
            ),
        };
    }
}
