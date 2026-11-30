<?php

return new PDO(
    'pgsql:host=localhost;port=5432;dbname=parking',
    'yas',
    '', // remplace par ton mdp postgres
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);