<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKImage;

class GTKImage extends TKImage
{
    protected \GtkPicture $widget;

    public function native(): \GtkPicture { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = is_null($this->file) ? \GtkPicture::new() : \GtkPicture::newForFilename($this->file);
    }

    protected function applyFile(?string $file): void { $this->widget->setFilename($file); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
