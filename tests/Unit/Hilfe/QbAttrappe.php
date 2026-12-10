<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ERechnung\Tests\Unit\Hilfe;

use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * IQueryBuilder-Attrappe für Unit-Tests: alle verkettbaren Methoden liefern den Builder selbst, Bedingungen werden
 * als Text mitgeschrieben ($this->qbProtokoll), executeQuery liefert die vorgegebenen Zeilen.
 */
trait QbAttrappe {
	/** @var list<string> */
	protected array $qbProtokoll = [];

	/** @param list<array<string, mixed>> $zeilen */
	protected function qb(array $zeilen = []): IQueryBuilder&MockObject {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'where', 'andWhere', 'orWhere', 'innerJoin', 'leftJoin', 'join', 'delete', 'update', 'insert', 'set', 'setValue', 'setMaxResults', 'setFirstResult', 'orderBy', 'addOrderBy', 'groupBy', 'setParameter'] as $m) {
			$qb->method($m)->willReturnCallback(function (mixed ...$a) use ($qb, $m): IQueryBuilder {
				$this->qbProtokoll[] = $m . '(' . implode(', ', array_map(static fn (mixed $x): string => is_scalar($x) ? (string)$x : get_debug_type($x), $a)) . ')';
				return $qb;
			});
		}
		$ex = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'neq', 'lt', 'lte', 'gt', 'gte', 'like', 'iLike', 'in', 'notIn', 'isNull', 'isNotNull'] as $m) {
			$ex->method($m)->willReturnCallback(static fn (mixed ...$a): string => $m . '(' . implode(', ', array_map(static fn (mixed $x): string => is_scalar($x) ? (string)$x : get_debug_type($x), $a)) . ')');
		}
		$qb->method('expr')->willReturn($ex);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $v): string => is_array($v) ? '[' . implode(',', $v) . ']' : "'" . (string)$v . "'");
		$r = $this->createMock(IResult::class);
		$rest = $zeilen;
		$r->method('fetch')->willReturnCallback(static function () use (&$rest): array|false {
			return array_shift($rest) ?? false;
		});
		$r->method('fetchOne')->willReturnCallback(static function () use (&$rest): mixed {
			$z = array_shift($rest);
			return $z === null ? false : reset($z);
		});
		$qb->method('executeQuery')->willReturn($r);
		$qb->method('executeStatement')->willReturn(1);
		return $qb;
	}
}
