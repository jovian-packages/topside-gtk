<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GFile;
use WeakMap;
use GtkEntry;
use GtkWidget;
use GtkTextView;
use GdkFileList;
use GtkDropTarget;
use GtkPropagationPhase;
use Surface\Toolkits\UI\TKPrimitive;

/**
 * Files dragged over primitives and dropped on them, each through a drop target on its own widget. GTK finds
 * the innermost under the pointer, passing over one that is disabled or hidden. It does not say how many
 * files a drag carries until they are dropped.
 */
class GTKFileDrops
{
    /** @var WeakMap<TKPrimitive, GtkDropTarget> */
    private WeakMap $targets;

    public function __construct()
    {
        $this->targets = new WeakMap();
    }

    public function accept(TKPrimitive $primitive, GtkWidget $widget): void
    {
        if (isset($this->targets[$primitive])) {
            return;
        }

        // Copying only: the files stay where they are and their paths are read.
        $target = GtkDropTarget::new('GdkFileList', GDK_ACTION_COPY);

        if ($widget instanceof GtkEntry || $widget instanceof GtkTextView) {
            // The text inside takes drops by itself, and is told after what holds it.
            $target->setPropagationPhase(GtkPropagationPhase::CAPTURE);
        }

        g_signal_connect($target, 'enter', static fn (GtkDropTarget $on, float $x, float $y): int => $primitive->filesEntered($x, $y, null) ? GDK_ACTION_COPY : 0);
        g_signal_connect($target, 'motion', static fn (GtkDropTarget $on, float $x, float $y): int => $primitive->filesMoved($x, $y) ? GDK_ACTION_COPY : 0);
        g_signal_connect($target, 'leave', static function () use ($primitive): void {
            $primitive->filesLeft();
        });
        g_signal_connect($target, 'drop', static fn (GtkDropTarget $on, mixed $files, float $x, float $y): bool => $primitive->filesDropped(self::paths($files), $x, $y));

        $widget->addController($target);
        $this->targets[$primitive] = $target;
    }

    public function forget(TKPrimitive $primitive, GtkWidget $widget): void
    {
        if (isset($this->targets[$primitive])) {
            $widget->removeController($this->targets[$primitive]);
            unset($this->targets[$primitive]);
        }
    }

    /**
     * The path of each file and folder, in the order they were dropped. One that is not on a disk has none.
     *
     * @return list<string>
     */
    private static function paths(mixed $files): array
    {
        return $files instanceof GdkFileList
            ? array_values(array_filter(array_map(static fn (GFile $file): ?string => $file->getPath(), $files->getFiles()), is_string(...)))
            : [];
    }
}
