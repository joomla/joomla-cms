<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Tree
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Tree;

use Joomla\CMS\Menu\MenuItem;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for NodeTrait and ImmutableNodeTrait.
 *
 * The traits are exercised through MenuItem, the only class in the CMS which uses them. That is
 * deliberate rather than convenient: NodeTrait::setParent() reaches into another node's protected
 * $_children, which PHP only allows between instances of the same class, so every node in a tree
 * has to be of one class anyway.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Tree
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('A tree node')]
class NodeTraitTest extends UnitTestCase
{
    /**
     * Builds a node with a distinct id.
     *
     * @param   integer  $id  The menu item id
     *
     * @return  MenuItem
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createNode(int $id): MenuItem
    {
        return new MenuItem(['id' => $id, 'title' => 'Item ' . $id]);
    }

    /**
     * Returns the ids of a list of nodes, discarding the array keys.
     *
     * @param   array  $nodes  The nodes
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function idsOf(array $nodes): array
    {
        return array_values(array_map(static fn ($node) => $node->id, $nodes));
    }

    /**
     * Tests the state of a node which has not been linked into a tree.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('starts out with no parent, no children and no siblings')]
    public function testFreshNodeIsUnlinked(): void
    {
        $node     = $this->createNode(1);
        $children = $node->getChildren();

        $this->assertNull($node->getParent());
        $this->assertFalse($node->hasParent());
        $this->assertSame([], $children);
        $this->assertFalse($node->hasChildren());
        $this->assertNull($node->getSibling());
        $this->assertNull($node->getSibling(false));
        $this->assertSame($node, $node->getRoot(), 'An unparented node is its own root');
    }

    /**
     * Tests that adding a child links the two nodes in both directions.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('is linked to its parent in both directions')]
    public function testAddChildLinksBothDirections(): void
    {
        $parent = $this->createNode(1);
        $child  = $this->createNode(2);

        $parent->addChild($child);

        $this->assertTrue($parent->hasChildren());
        $this->assertSame([2], $this->idsOf($parent->getChildren()));
        $this->assertSame($parent, $child->getParent());
        $this->assertTrue($child->hasParent());
    }

    /**
     * Tests that the siblings are chained in the order the children were added.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('is chained to its left and right siblings')]
    public function testSiblingsAreChainedInInsertionOrder(): void
    {
        $parent = $this->createNode(1);
        $first  = $this->createNode(2);
        $second = $this->createNode(3);
        $third  = $this->createNode(4);

        $parent->addChild($first);
        $parent->addChild($second);
        $parent->addChild($third);

        $this->assertNull($first->getSibling(false), 'The first child has no left sibling');
        $this->assertSame($second, $first->getSibling());

        $this->assertSame($first, $second->getSibling(false));
        $this->assertSame($third, $second->getSibling());

        $this->assertSame($second, $third->getSibling(false));
        $this->assertNull($third->getSibling(), 'The last child has no right sibling');
    }

    /**
     * Tests that a sibling can also be assigned explicitly.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('accepts an explicitly assigned sibling on either side')]
    public function testSiblingCanBeSetExplicitly(): void
    {
        $node  = $this->createNode(1);
        $left  = $this->createNode(2);
        $right = $this->createNode(3);

        $node->setSibling($right);
        $node->setSibling($left, false);

        $this->assertSame($right, $node->getSibling());
        $this->assertSame($left, $node->getSibling(false));
    }

    /**
     * Tests that giving a node a new parent detaches it from the old one.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('is detached from its old parent when it is given a new one')]
    public function testReParentingDetachesFromTheOldParent(): void
    {
        $oldParent = $this->createNode(1);
        $newParent = $this->createNode(2);
        $child     = $this->createNode(3);

        $oldParent->addChild($child);
        $newParent->addChild($child);

        $this->assertSame([], $this->idsOf($oldParent->getChildren()));
        $this->assertFalse($oldParent->hasChildren());
        $this->assertSame([3], $this->idsOf($newParent->getChildren()));
        $this->assertSame($newParent, $child->getParent());
    }

    /**
     * Tests that the recursive listing walks the tree depth first.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('lists its descendants depth first')]
    public function testRecursiveChildrenAreDepthFirst(): void
    {
        $root  = $this->createNode(1);
        $alpha = $this->createNode(2);
        $inner = $this->createNode(3);
        $beta  = $this->createNode(4);

        $root->addChild($alpha);
        $alpha->addChild($inner);
        $root->addChild($beta);

        $this->assertSame([2, 4], $this->idsOf($root->getChildren()));
        $this->assertSame([2, 3, 4], $this->idsOf($root->getChildren(true)));
    }

    /**
     * Tests that a nested node finds the top of its tree.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('walks up to the top of the tree to find its root')]
    public function testRootIsFoundFromAnyDepth(): void
    {
        $root       = $this->createNode(1);
        $child      = $this->createNode(2);
        $grandchild = $this->createNode(3);

        $root->addChild($child);
        $child->addChild($grandchild);

        $this->assertSame($root, $grandchild->getRoot());
        $this->assertSame($root, $child->getRoot());
        $this->assertSame($root, $root->getRoot());
    }

    /**
     * Tests that removing a child detaches it from the parent's list.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('is dropped from its parent when it is removed')]
    public function testRemovedChildIsDroppedFromTheParent(): void
    {
        $parent = $this->createNode(1);
        $first  = $this->createNode(2);
        $second = $this->createNode(3);

        $parent->addChild($first);
        $parent->addChild($second);

        $parent->removeChild($second);

        $this->assertSame([2], $this->idsOf($parent->getChildren()));
    }

    /**
     * Tests that removing a child leaves a gap in the array keys.
     *
     * The entry is unset rather than spliced out, so the remaining children keep the keys they had.
     * Anything comparing the list has to reindex it first, which is why the helper in this class
     * does. This pins the current behaviour rather than endorsing it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('leaves a gap in the keys of its parent when it is removed')]
    public function testRemovingAChildLeavesAGapInTheKeys(): void
    {
        $parent = $this->createNode(1);

        $parent->addChild($this->createNode(2));
        $middle = $this->createNode(3);
        $parent->addChild($middle);
        $parent->addChild($this->createNode(4));

        $parent->removeChild($middle);

        $this->assertSame([0, 2], array_keys($parent->getChildren()));
    }

    /**
     * Tests that removing a child leaves the removed node's own links behind.
     *
     * removeChild() only takes the node out of the parent's list. It neither clears the removed
     * node's parent reference nor repairs the sibling chain of the children which remain, so both
     * still point at nodes which are no longer in the tree.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @todo    removeChild() should clear the removed node's parent and repair the sibling chain.
     */
    #[TestDox('keeps stale parent and sibling references after being removed (known defect)')]
    public function testRemovedChildKeepsStaleReferences(): void
    {
        $parent = $this->createNode(1);
        $first  = $this->createNode(2);
        $second = $this->createNode(3);

        $parent->addChild($first);
        $parent->addChild($second);

        $parent->removeChild($second);

        $this->assertSame($parent, $second->getParent(), 'The removed node still points at its old parent');
        $this->assertSame($second, $first->getSibling(), 'The sibling chain is not repaired');
    }

    /**
     * Tests that the right child is removed even when two of them carry the same data.
     *
     * removeChild() looks the node up with a non-strict array_search(), so it compares by value.
     * Linking the children gives them different sibling references, which is what keeps them
     * distinguishable in practice.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('removes the right child even when two of them hold the same data')]
    public function testRemovesTheIntendedChildAmongEqualOnes(): void
    {
        $parent = $this->createNode(1);
        $first  = new MenuItem(['id' => 7, 'title' => 'Same']);
        $second = new MenuItem(['id' => 7, 'title' => 'Same']);

        $parent->addChild($first);
        $parent->addChild($second);

        $parent->removeChild($second);

        $remaining = $parent->getChildren();

        $this->assertCount(1, $remaining);
        $this->assertSame($first, reset($remaining));
    }

    /**
     * Tests that the children are handed out by reference.
     *
     * getChildren() is declared as returning a reference, so a caller which takes the result by
     * reference is holding the node's own array.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('hands out its children by reference')]
    public function testChildrenAreHandedOutByReference(): void
    {
        $parent = $this->createNode(1);
        $parent->addChild($this->createNode(2));

        $children   = &$parent->getChildren();
        $children[] = $this->createNode(3);

        $this->assertCount(2, $parent->getChildren());
    }
}
