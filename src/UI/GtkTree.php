<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkLabel;
use GtkListView;
use GtkSignalListItemFactory;
use GtkSingleSelection;
use GtkStringList;
use GtkTreeExpander;
use GtkTreeListModel;
use Surface\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TreeNode;

class GTKTree extends TKTree
{
    protected GtkListView $widget;

    protected GtkSingleSelection $selection;

    protected GtkStringList $rootModel;

    /** @var list<TreeNode> */
    protected array $flatNodes = [];

    public function native(): GtkListView { return $this->widget; }

    public function selectionModel(): GtkSingleSelection { return $this->selection; }

    protected function bootstrapNative(): void
    {
        $this->rootModel = GtkStringList::new([]);
        $treeModel = GtkTreeListModel::new($this->rootModel, false, true, static fn($item) => null);
        $this->selection = GtkSingleSelection::new($treeModel);

        $factory = GtkSignalListItemFactory::new();
        g_signal_connect($factory, 'setup', static function ($f, $item): void {
            $expander = GtkTreeExpander::new();
            $expander->setChild(GtkLabel::new(''));
            $item->setChild($expander);
        });
        g_signal_connect($factory, 'bind', function ($f, $item): void {
            $pos = $item->getPosition();
            $expander = $item->getChild();
            if ($expander instanceof GtkTreeExpander) {
                $label = $expander->getChild();
                if ($label instanceof GtkLabel && isset($this->flatNodes[$pos])) {
                    $label->setText($this->flatNodes[$pos]->label);
                }
            }
        });

        $this->widget = GtkListView::new($this->selection, $factory);
        g_signal_connect($this->selection, 'notify::selected', function (): void {
            $idx = $this->selection->getSelected();
            if (isset($this->flatNodes[$idx])) {
                $this->nodeSelected($this->flatNodes[$idx]->id);
            }
        });

        $this->applyNodes($this->nodes);
    }

    protected function applyNodes(array $nodes): void
    {
        $this->flatNodes = [];
        $this->flatten($nodes);
        $labels = array_map(static fn(TreeNode $n): string => $n->label, $this->flatNodes);
        $this->rootModel->splice(0, $this->rootModel->getNItems(), $labels);
    }

    /**
     * @param list<TreeNode> $nodes
     */
    private function flatten(array $nodes): void
    {
        foreach ($nodes as $node) {
            $this->flatNodes[] = $node;
            if ($node->expanded && $node->children !== []) {
                $this->flatten($node->children);
            }
        }
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            return;
        }
        foreach ($this->flatNodes as $idx => $node) {
            if ($node->id === $id) {
                $this->selection->setSelected($idx);

                return;
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->setVisible(false); }
}
