<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class LessArithmeticTest extends TestCase {
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_arithmetic_operands_declare_the_parentheses_flag(): void {
		require_once __DIR__ . '/../base/inc/lib/Less/Autoloader.php';
		Less_Autoloader::register();

		$this->assertObjectHasProperty( 'parensInOp', new Less_Tree_Dimension( 2 ) );

		$parser = new Less_Parser();
		$parser->parse( '.test { width: 2 * 3px; height: (2px + 3px) * 4; }' );
		$css = $parser->getCss();

		$this->assertStringContainsString( 'width: 6px', $css );
		$this->assertStringContainsString( 'height: 20px', $css );
	}
}
