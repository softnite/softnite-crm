<?php

namespace Tests\Feature\Security;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Every class named in app/ must exist: a forgotten "use" line is otherwise only noticed when that line runs. */
class MissingImportsTest extends TestCase
{
    public function test_every_class_used_in_the_app_exists(): void
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $missing = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            $collector = new class extends NodeVisitorAbstract
            {
                /** @var array<string, int> class name => line */
                public array $names = [];

                public function enterNode(Node $node)
                {
                    // Foo::x, new Foo, instanceof Foo, catch (Foo), extends / implements / use Foo, type hints
                    if ($node instanceof Node\Name\FullyQualified && ! $node->getAttribute('isFunctionOrConst')) {
                        $this->names[$node->toString()] ??= $node->getStartLine();
                    }
                    if ($node instanceof Node\Expr\FuncCall || $node instanceof Node\Expr\ConstFetch) {
                        $node->name->setAttribute('isFunctionOrConst', true);
                    }

                    return null;
                }
            };
            $traverser = new NodeTraverser(new NameResolver);
            $traverser->addVisitor($collector);
            $traverser->traverse($parser->parse($file->getContents()));

            foreach ($collector->names as $name => $line) {
                if (! class_exists($name) && ! interface_exists($name) && ! trait_exists($name) && ! enum_exists($name)) {
                    $missing[] = $file->getRelativePathname().":$line uses $name";
                }
            }
        }

        $this->assertSame([], $missing, "Classes that do not exist (forgotten import?):\n".implode("\n", $missing));
    }
}
