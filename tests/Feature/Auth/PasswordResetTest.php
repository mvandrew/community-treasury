<?php

test('built in password recovery is unavailable', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password')->assertNotFound();
    $this->get('/reset-password/example')->assertNotFound();
    $this->post('/reset-password')->assertNotFound();
});
