<?php

// Sans clearInterval, la sortie de la souris cree un 2e minuteur que le bouton pause n'arrete plus.
test('la sortie de la souris ne cumule pas les minuteurs du carrousel', function () {
    $vue = file_get_contents(resource_path('views/pages/blocks/_galerie.blade.php'));

    expect($vue)->toContain("{ clearInterval(timer); timer = setInterval(scrollNext, interval); }");
});
