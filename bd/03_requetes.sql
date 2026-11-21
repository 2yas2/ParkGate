-- 03_requetes.sql : les dix questions posées à la base "parking".
-- Les paramètres (? côté Java, :nom côté PHP) sont remplacés ici par des valeurs du jeu de données.

-- Q1. La borne est-elle déclarée, et dans quel sens fonctionne-t-elle ?
SELECT sensBorne, idParking
FROM Borne
WHERE idBorne = 'ENTREE-1';

-- Q2. Le véhicule est-il couvert par un abonnement valide à la date de référence ?
SELECT COUNT(*) AS nbAbonnements
FROM Couvrir c
JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
WHERE c.immatriculation = 'AB-123-CD'
  AND a.statutAbonnement = 'actif'
  AND DATE '2026-10-05' BETWEEN a.dateDebut AND a.dateFin;

-- Q3. Si ce n'est pas le cas, le véhicule a-t-il déjà été couvert ?
SELECT COUNT(*) AS dejaAbonne
FROM Couvrir
WHERE immatriculation = 'JK-789-LM';

-- Q4. Le véhicule a-t-il déjà un stationnement en cours ?
SELECT COUNT(*) AS dejaPresent
FROM Stationnement
WHERE immatriculation = 'VW-987-XY'
  AND dateHeureSortie IS NULL;

-- Q5. Combien reste-t-il de places libres ?
SELECT p.nbPlacesTotal - COUNT(s.idStationnement) AS libres
FROM Parking p
LEFT JOIN Stationnement s ON s.idParking = p.idParking
                          AND s.dateHeureSortie IS NULL
WHERE p.idParking = 1
GROUP BY p.nbPlacesTotal;

-- Q6. Combien d'entrées et de véhicules différents le parking reçoit-il chaque jour ?
SELECT CAST(s.dateHeureEntree AS DATE) AS jour,
       COUNT(*) AS nbEntrees,
       COUNT(DISTINCT s.immatriculation) AS nbVehicules
FROM Stationnement s
WHERE s.idParking = 1
GROUP BY CAST(s.dateHeureEntree AS DATE)
ORDER BY jour;

-- Q7. Combien d'abonnements chaque formule a-t-elle vendus, et pour quelles recettes ?
SELECT f.libelleFormule,
       COUNT(a.idAbonnement) AS nbAbonnements,
       COALESCE(SUM(f.prixFormule), 0) AS recettes
FROM Formule f
LEFT JOIN Abonnement a ON a.idFormule = f.idFormule
GROUP BY f.idFormule, f.libelleFormule
ORDER BY recettes DESC;

-- Q8. Quels sont les abonnements de l'abonné connecté et les véhicules couverts ?
SELECT a.idAbonnement, f.libelleFormule, a.dateDebut,
       a.dateFin, a.statutAbonnement, v.immatriculation,
       v.marqueVehicule, v.modeleVehicule
FROM Abonnement a
JOIN Formule f ON f.idFormule = a.idFormule
JOIN Couvrir c ON c.idAbonnement = a.idAbonnement
JOIN Vehicule v ON v.immatriculation = c.immatriculation
WHERE a.idUtilisateur = 1
ORDER BY a.dateDebut DESC, v.immatriculation;

-- Q9. Quel est l'historique de ses stationnements ?
SELECT s.immatriculation, s.dateHeureEntree, s.dateHeureSortie
FROM Stationnement s
WHERE EXISTS (SELECT 1 FROM Couvrir c
              JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
              WHERE c.immatriculation = s.immatriculation
                AND a.idUtilisateur = 1
                AND CAST(s.dateHeureEntree AS DATE)
                    BETWEEN a.dateDebut AND a.dateFin)
ORDER BY s.dateHeureEntree DESC
LIMIT 20;

-- Q10. Quelle borne cumule le plus d'incidents ?
SELECT b.idBorne, b.sensBorne, COUNT(*) AS nbIncidents
FROM Incident i
JOIN Borne b ON b.idBorne = i.idBorne
GROUP BY b.idBorne, b.sensBorne
HAVING COUNT(*) = (SELECT MAX(nb)
                   FROM (SELECT COUNT(*) AS nb
                         FROM Incident
                         GROUP BY idBorne) AS parBorne);

