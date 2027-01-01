USE cpu_carpool;

DELETE c1 FROM challenger c1
JOIN challenger c2 ON c1.challengeID = c2.challengeID AND c1.userID = c2.userID AND c1.challengerID > c2.challengerID;

DELETE u1 FROM user_badge u1
JOIN user_badge u2 ON u1.userID = u2.userID AND u1.badgeID = u2.badgeID AND u1.collectedID > u2.collectedID;

ALTER TABLE challenger ADD UNIQUE (challengeID, userID);
ALTER TABLE user_badge ADD UNIQUE (userID, badgeID);
