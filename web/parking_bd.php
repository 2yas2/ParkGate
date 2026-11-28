<?php

return new PDO(
    'pgsql:host=localhost;port=5432;dbname=parking_test',
    'postgres',
    'TON_MDP', // remplace par ton mdp postgres
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);