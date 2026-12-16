<?php

// Theme Sombre : @tailwindcss/forms peint les champs en blanc alors que le texte herite devient clair.
test('les champs de l administration suivent les couleurs du theme', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain("input:where(:not([type='checkbox'], [type='radio']")
        ->toContain('background-color: rgb(var(--color-surface-rgb));')
        ->toContain('color: rgb(var(--color-text-rgb));');
});
