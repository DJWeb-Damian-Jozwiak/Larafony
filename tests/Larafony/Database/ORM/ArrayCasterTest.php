<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM;

use Larafony\Framework\Database\ORM\Attributes\ArrayCaster;
use PHPUnit\Framework\TestCase;

class ArrayCasterTest extends TestCase
{
    public function testJsonObjectWithSeveralKeys(): void
    {
        $this->assertSame(['user_id' => 5, 'ip' => '127.0.0.1'], ArrayCaster::toArray('{"user_id":5,"ip":"127.0.0.1"}'));
    }

    public function testJsonList(): void
    {
        $this->assertSame(['a', 'b,c'], ArrayCaster::toArray('["a","b,c"]'));
    }

    public function testCommaSeparatedList(): void
    {
        $this->assertSame(['a', 'b', 'c'], ArrayCaster::toArray('a,b,c'));
    }

    public function testSingleValue(): void
    {
        $this->assertSame(['admin'], ArrayCaster::toArray('admin'));
    }

    public function testCastBackEncodesJson(): void
    {
        $this->assertSame('{"a":1,"b":[2,3]}', ArrayCaster::castBack(['a' => 1, 'b' => [2, 3]]));
    }
}
