<?php

use Jovian\UIToolkits\GTK\Menus\GTKMenuBar;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;

it('builds, updates, and releases a native GTK GMenu model from a MenuBar DTO', function () {
    $bar = MenuBar::make(
        Menu::make(
            'File',
            Item::make('New', 'file.new'),
            Separator::make(),
            Toggle::make('Wrap', 'view.wrap', true),
            Choice::make('view.theme', ['light' => 'Light', 'dark' => 'Dark'], 'dark'),
            StandardItem::quit(),
        ),
    );

    $native = new GTKMenuBar(null, true);
    $native->sync($bar, true, function (string $id, bool|string|null $value = null): void {});

    expect($native->model()->getNItems())->toBe(1);

    $native->release();

    expect($native->model()->getNItems())->toBe(0);
});
