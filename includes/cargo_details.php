<?php
function cargo_categories(): array {return ['Furniture','Construction Materials','Appliances & Electronics','Food & Beverages','General Goods','Other'];}
function cargo_units(): array {return ['Pieces','Boxes','Sacks','Pallets','Crates','Bundles','Loads','Units'];}
function cargo_display_name(array $cargo): string {
    $item=trim((string)($cargo['cargo_type']??''));$category=trim((string)($cargo['cargo_category']??''));
    return ($category!==''?$category.($item!==''?' · ':''):'').($item!==''?$item:($category===''?'Cargo not specified':''));
}
function cargo_quantity_display(array $cargo): string {
    return ($cargo['cargo_quantity']??'Not recorded').' '.strtolower($cargo['cargo_unit']??'Units');
}
