<?php

declare(strict_types=1);

namespace Tests;

use OCA\YetAnotherShoppingList\Service\CookbookService;
use PHPUnit\Framework\TestCase;

/**
 * Cookbook import parsing (PLAN Section 7): schema.org Recipe JSON +
 * quantity-split heuristic.
 */
class CookbookParserTest extends TestCase {

	public function testParseRecipeExtractsNameYieldAndIngredients(): void {
		$json = [
			'name' => 'Apfelkuchen',
			'recipeYield' => '12 Stück',
			'recipeIngredient' => [
				'200 g Mehl',
				'4 Äpfel',
				'1 TL Zimt',
				'',
			],
		];

		$parsed = CookbookService::parseRecipe($json);

		$this->assertSame('Apfelkuchen', $parsed['name']);
		$this->assertSame('12 Stück', $parsed['note']);
		$this->assertCount(3, $parsed['items']);
	}

	public function testParseRecipeHandlesArrayYield(): void {
		$parsed = CookbookService::parseRecipe([
			'name' => 'Soup',
			'recipeYield' => ['4 portions'],
			'recipeIngredient' => [],
		]);
		$this->assertSame('4 portions', $parsed['note']);
		$this->assertSame([], $parsed['items']);
	}

	public function testParseRecipeToleratesMissingFields(): void {
		$parsed = CookbookService::parseRecipe([]);
		$this->assertSame('', $parsed['name']);
		$this->assertSame('', $parsed['note']);
		$this->assertSame([], $parsed['items']);
	}

	public function testSplitIngredientWithGrams(): void {
		$this->assertSame(
			['qty' => '200 g', 'name' => 'Mehl'],
			CookbookService::splitIngredient('200 g Mehl')
		);
	}

	public function testSplitIngredientWithTeaspoon(): void {
		$this->assertSame(
			['qty' => '1 TL', 'name' => 'Salz'],
			CookbookService::splitIngredient('1 TL Salz')
		);
	}

	public function testSplitIngredientWithFraction(): void {
		$split = CookbookService::splitIngredient('1/2 tsp vanilla');
		$this->assertSame('1/2 tsp', $split['qty']);
		$this->assertSame('vanilla', $split['name']);
	}

	public function testSplitIngredientWithPlainCount(): void {
		$this->assertSame(
			['qty' => '4', 'name' => 'Äpfel'],
			CookbookService::splitIngredient('4 Äpfel')
		);
	}

	public function testSplitIngredientWithoutLeadingQuantity(): void {
		$this->assertSame(
			['qty' => '', 'name' => 'ca. 500 g Butter'],
			CookbookService::splitIngredient('ca. 500 g Butter')
		);
	}
}