BEGIN;

INSERT INTO Parking (idParking, nomParking, adresseParking, nbPlacesTotal) VALUES
      (1, 'Parking privé Les Tilleuls', '12 rue des Tilleuls, 95000 Cergy', 120);

INSERT INTO Borne (idBorne, sensBorne, idParking) VALUES
      ('ENTREE-1', 'E', 1),
      ('ENTREE-2', 'E', 1),
      ('SORTIE-1', 'S', 1),
      ('SORTIE-2', 'S', 1);

INSERT INTO BorneEntree (idBorne) VALUES ('ENTREE-1'), ('ENTREE-2');
INSERT INTO BorneSortie (idBorne) VALUES ('SORTIE-1'), ('SORTIE-2');

INSERT INTO Formule (idFormule, libelleFormule, prixFormule, dureeMois, nbVehiculesMax) VALUES
      (1, 'mensuelle', 60.00, 1, 1),
      (2, 'trimestrielle', 165.00, 3, 2),
      (3, 'annuelle', 600.00, 12, 3);

INSERT INTO Utilisateur (idUtilisateur, login, motDePasse, roleUtilisateur, dernierAcces,
      nomAbonne, prenomAbonne, emailAbonne, telAbonne) VALUES
      (1, 'gerant', '$2y$10$7pAbyWGxowzc5v2IKYrHbO7h8jk9kmy5sB8Y6OqAisi2WOY7bh1h2', 'gerant', '2026-10-04 18:22:00', NULL, NULL, NULL, NULL),
      (2, 'lmartin', '$2y$10$Apxh4Ga/A3kvok7mSRoyy.ypyqjH3NaEcKGFtN.BxtBrgiPPr8rCS', 'abonne', '2026-10-03 21:05:00', 'Martin', 'Lucas', 'lucas.martin@mail.fr', '0612345678'),
      (3, 'sbenali', '$2y$10$J1I0ehh8AWCbfhaRqDTxduHMNj63B02I768vDsySqegQXHNhblW/C', 'abonne', '2026-09-29 12:40:00', 'Benali', 'Sarah', 'sarah.benali@mail.fr', '0623456789'),
      (4, 'tnguyen', '$2y$10$31aIyHuFxeymf8uUM1N/Ze3j3VYGSdFwUcTDWkSA1Afn/2pv2VFbq', 'abonne', '2026-10-01 08:15:00', 'Nguyen', 'Thomas', 'thomas.nguyen@mail.fr', '0634567890'),
      (5, 'adiallo', '$2y$10$XLRcacLRoMo8/EVBhFUBL.9WqzytzaOs4TMrsu9R1P125DaFNeGpO', 'abonne', NULL, 'Diallo', 'Aminata', 'aminata.diallo@mail.fr', NULL),
      (6, 'jpetit', '$2y$10$BFSIYtEQcOIjLME3i4lRguwM9huPKypWs/xqWVBThB2y7FoYsNewO', 'abonne', '2026-10-02 19:30:00', 'Petit', 'Julien', 'julien.petit@mail.fr', '0645678901'),
      (7, 'cmoreau', '$2y$10$WK.0mC53pEEUyF5r2pkF0OctrZGfff5eS3NmIgxXo8F3FqINlMN/.', 'abonne', '2026-10-01 10:02:00', 'Moreau', 'Camille', 'camille.moreau@mail.fr', '0656789012'),
      (8, 'khaddad', '$2y$10$czM5MRjHYsKG5tPhxrbsrO4Xg9iHpBStkQOE3gYO636YwXGDKm4ju', 'abonne', '2026-09-12 09:48:00', 'Haddad', 'Karim', 'karim.haddad@mail.fr', '0667890123'),
      (9, 'elaurent', '$2y$10$WfnZn1yUXGBdm/Rr7gdctOLCrWsAKsxH3uSmwzEHyOQQHVURJ/pNa', 'abonne', '2026-10-04 11:11:00', 'Laurent', 'Emma', 'emma.laurent@mail.fr', '0678901234'),
      (10, 'hgarcia', '$2y$10$fqph1eC7Qk2tT3KPDDyKKeJJsALIjsh14imWID9f2UcdNwFJo/GhC', 'abonne', NULL, 'Garcia', 'Hugo', 'hugo.garcia@mail.fr', NULL),
      (11, 'ifofana', '$2y$10$L6koqWK3f0FX1AvwXAdM9.vfl.BuGDAktSI.OiW6x4SPQl6vrqRbK', 'abonne', '2026-09-20 16:37:00', 'Fofana', 'Inès', 'ines.fofana@mail.fr', '0689012345'),
      (12, 'nroux', '$2y$10$fxD5tc5A/Qek9qvB/mZJXe81EDoKWTjb/cg3Mr5l6EiSDPDV8ObkW', 'abonne', '2026-09-01 18:03:00', 'Roux', 'Nathan', 'nathan.roux@mail.fr', '0690123456');

INSERT INTO Vehicule (immatriculation, marqueVehicule, modeleVehicule) VALUES
    ('AB-123-CD', 'Peugeot', '208'),
    ('AB-456-CD', 'Renault', 'Kangoo'),
    ('JK-789-LM', 'Renault', 'Clio'),
    ('KL-012-MN', 'Toyota', 'Yaris'),
    ('KL-345-MN', 'Toyota', 'C-HR'),
    ('NP-321-QR', 'Citroën', 'C3'),
    ('RS-654-TV', 'Dacia', 'Sandero'),
    ('VW-987-XY', 'Volkswagen', 'Golf'),
    ('ZA-111-BC', 'Fiat', '500'),
    ('CD-222-EF', 'Tesla', 'Model 3'),
    ('CD-333-EF', 'Renault', 'Zoé'),
    ('CD-444-EF', 'Peugeot', '3008'),
    ('GH-555-JK', 'Kia', 'Picanto'),
    ('LM-666-NP', 'Skoda', 'Octavia'),
    ('PQ-777-RS', 'Hyundai', 'i20');

INSERT INTO Abonnement (idAbonnement, dateDebut, dateFin, statutAbonnement, idUtilisateur, idFormule) VALUES
    (1, '2026-01-15', '2027-01-14', 'actif', 2, 3),
    (2, '2026-09-01', '2026-09-30', 'expire', 3, 1),
    (3, '2026-08-01', '2026-10-31', 'actif', 4, 2),
    (4, '2025-11-01', '2026-10-31', 'actif', 5, 3),
    (5, '2026-10-01', '2026-10-31', 'actif', 6, 1),
    (6, '2026-07-01', '2026-09-30', 'expire', 7, 2),
    (7, '2026-10-01', '2026-12-31', 'actif', 7, 2),
    (8, '2026-09-10', '2026-10-09', 'resilie', 8, 1),
    (9, '2026-03-01', '2027-02-28', 'actif', 9, 3),
    (10, '2026-10-01', '2026-10-31', 'actif', 10, 1),
    (11, '2026-09-15', '2026-12-14', 'actif', 11, 2),
    (12, '2026-09-01', '2027-08-31', 'actif', 12, 3);

INSERT INTO Couvrir (idAbonnement, immatriculation) VALUES
    (1, 'AB-123-CD'),
    (1, 'AB-456-CD'),
    (2, 'JK-789-LM'),
    (3, 'KL-012-MN'),
    (3, 'KL-345-MN'),
    (4, 'NP-321-QR'),
    (5, 'RS-654-TV'),
    (6, 'VW-987-XY'),
    (7, 'VW-987-XY'),
    (8, 'ZA-111-BC'),
    (9, 'CD-222-EF'),
    (9, 'CD-333-EF'),
    (9, 'CD-444-EF'),
    (10, 'GH-555-JK'),
    (11, 'LM-666-NP'),
    (12, 'PQ-777-RS');

INSERT INTO Stationnement (dateHeureEntree, dateHeureSortie, immatriculation, idParking) VALUES
    ('2026-09-28 08:04', '2026-09-28 18:20', 'AB-123-CD', 1),
    ('2026-09-28 09:12', '2026-09-28 17:45', 'JK-789-LM', 1),
    ('2026-09-28 19:30', '2026-09-29 07:55', 'NP-321-QR', 1),
    ('2026-09-29 08:10', '2026-09-29 18:02', 'AB-123-CD', 1),
    ('2026-09-29 18:40', '2026-09-30 08:12', 'CD-222-EF', 1),
    ('2026-09-30 09:05', '2026-09-30 18:30', 'JK-789-LM', 1),
    ('2026-09-30 07:50', '2026-09-30 12:35', 'KL-012-MN', 1),
    ('2026-10-01 08:05', '2026-10-01 18:12', 'AB-123-CD', 1),
    ('2026-10-01 20:15', '2026-10-02 07:40', 'LM-666-NP', 1),
    ('2026-10-01 13:00', '2026-10-01 14:20', 'ZA-111-BC', 1),
    ('2026-10-02 08:01', '2026-10-02 17:54', 'AB-123-CD', 1),
    ('2026-10-02 10:30', '2026-10-02 16:05', 'CD-333-EF', 1),
    ('2026-10-02 19:10', '2026-10-03 08:20', 'NP-321-QR', 1),
    ('2026-10-03 21:00', '2026-10-04 09:30', 'GH-555-JK', 1),
    ('2026-10-03 14:00', '2026-10-03 17:15', 'AB-456-CD', 1),
    ('2026-10-03 20:00', NULL, 'VW-987-XY', 1),
    ('2026-10-04 18:00', NULL, 'RS-654-TV', 1),
    ('2026-10-04 19:30', NULL, 'CD-222-EF', 1),
    ('2026-10-04 22:10', NULL, 'GH-555-JK', 1),
    ('2026-10-05 06:45', NULL, 'LM-666-NP', 1),
    ('2026-10-05 07:30', NULL, 'KL-345-MN', 1);

INSERT INTO Incident (idIncident, dateHeureIncident, typeIncident, plaqueLue, incidentResolu, idBorne) VALUES
    (51, '2026-09-28 07:52', 'plaque illisible', 'A8-123-CD', true, 'ENTREE-1'),
    (52, '2026-09-29 18:40', 'passage en force', NULL, true, 'SORTIE-1'),
    (53, '2026-10-01 12:15', 'panne', NULL, true, 'ENTREE-2'),
    (54, '2026-10-02 09:03', 'sortie sans entree', 'RS-654-TV', true, 'SORTIE-1'),
    (55, '2026-10-03 23:41', 'plaque illisible', 'GH-55-IJ', false, 'ENTREE-1'),
    (56, '2026-10-04 15:20', 'panne', NULL, false, 'SORTIE-2');

SELECT setval(pg_get_serial_sequence('utilisateur', 'idutilisateur'), (SELECT MAX(idUtilisateur) FROM Utilisateur));
SELECT setval(pg_get_serial_sequence('abonnement', 'idabonnement'), (SELECT MAX(idAbonnement) FROM Abonnement));
SELECT setval(pg_get_serial_sequence('incident', 'idincident'), (SELECT MAX(idIncident) FROM Incident));

COMMIT;
