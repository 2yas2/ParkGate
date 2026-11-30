-- Q1 : la borne existe ? c'est une entrée ou une sortie ?
SELECT sensBorne, idParking
FROM Borne
WHERE idBorne = 'ENTREE-1';

-- Q2 : la voiture a un abonnement actif le 05/10/2026 ?
SELECT COUNT(*) AS nbAbonnements
FROM Couvrir c
JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
WHERE c.immatriculation = 'AB-123-CD'
  AND a.statutAbonnement = 'actif'
  AND DATE '2026-10-05' BETWEEN a.dateDebut AND a.dateFin;

-- Q3 : la voiture a déjà été abonnée (même expiré) ?
SELECT COUNT(*) AS dejaAbonne
FROM Couvrir
WHERE immatriculation = 'JK-789-LM';

-- Q4 : la voiture est déjà dans le parking ?
SELECT COUNT(*) AS dejaPresent
FROM Stationnement
WHERE immatriculation = 'VW-987-XY'
  AND dateHeureSortie IS NULL;

-- Q5 : combien de places libres ?
SELECT p.nbPlacesTotal - COUNT(s.idStationnement) AS libres
FROM Parking p
LEFT JOIN Stationnement s ON s.idParking = p.idParking
                          AND s.dateHeureSortie IS NULL
WHERE p.idParking = 1
GROUP BY p.nbPlacesTotal;

-- Q6 : combien d'entrées et de voitures différentes par jour ?
SELECT CAST(s.dateHeureEntree AS DATE) AS jour,
       COUNT(*) AS nbEntrees,
       COUNT(DISTINCT s.immatriculation) AS nbVehicules
FROM Stationnement s
WHERE s.idParking = 1
GROUP BY CAST(s.dateHeureEntree AS DATE)
ORDER BY jour;

-- Q7 : combien d'abonnements vendus et combien d'argent par formule ?
SELECT f.libelleFormule,
       COUNT(a.idAbonnement) AS nbAbonnements,
       COALESCE(SUM(f.prixFormule), 0) AS recettes
FROM Formule f
LEFT JOIN Abonnement a ON a.idFormule = f.idFormule
GROUP BY f.idFormule, f.libelleFormule
ORDER BY recettes DESC;

-- Q8 : les abonnements de l'abonné et ses voitures ?
SELECT a.idAbonnement, f.libelleFormule, a.dateDebut,
       a.dateFin, a.statutAbonnement, v.immatriculation,
       v.marqueVehicule, v.modeleVehicule
FROM Abonnement a
JOIN Formule f ON f.idFormule = a.idFormule
JOIN Couvrir c ON c.idAbonnement = a.idAbonnement
JOIN Vehicule v ON v.immatriculation = c.immatriculation
WHERE a.idUtilisateur = 2
ORDER BY a.dateDebut DESC, v.immatriculation;

-- Q9 : l'historique des entrées/sorties de l'abonné ?
SELECT s.immatriculation, s.dateHeureEntree, s.dateHeureSortie
FROM Stationnement s
WHERE EXISTS (SELECT 1 FROM Couvrir c
              JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
              WHERE c.immatriculation = s.immatriculation
                AND a.idUtilisateur = 2
                AND CAST(s.dateHeureEntree AS DATE)
                    BETWEEN a.dateDebut AND a.dateFin)
ORDER BY s.dateHeureEntree DESC
LIMIT 20;

-- Q10 : quelle borne a eu le plus d'incidents ?
SELECT b.idBorne, b.sensBorne, COUNT(*) AS nbIncidents
FROM Incident i
JOIN Borne b ON b.idBorne = i.idBorne
GROUP BY b.idBorne, b.sensBorne
HAVING COUNT(*) = (SELECT MAX(nb)
                   FROM (SELECT COUNT(*) AS nb
                         FROM Incident
                         GROUP BY idBorne) AS parBorne);

