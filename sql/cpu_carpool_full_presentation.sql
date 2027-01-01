-- =====================================================================
-- CPU (Carpooling University) - FULL DATABASE (tables + test data)
-- One file: import it in phpMyAdmin (Import tab, or paste into SQL tab).
-- It DROPS and re-creates cpu_carpool, so it is also a full reset.
--
-- Changes from the old cpu_carpool.sql:
--   * booking.status  + 'Cancelled'   (driver cancels a ride)
--   * badge.type      new column      (what the badge target counts)
-- Column names use camelCase (e.g. "Phone number" -> phoneNumber)
-- =====================================================================

DROP DATABASE IF EXISTS cpu_carpool;
CREATE DATABASE cpu_carpool CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE cpu_carpool;

-- ---------------------------------------------------------------------
-- Station
-- ---------------------------------------------------------------------
CREATE TABLE `station` (
  `stationID`   VARCHAR(4)    NOT NULL,              -- Snnn, e.g. S001
  `stationName` VARCHAR(50)   NOT NULL,
  `distance`    DECIMAL(3,1)  NOT NULL,              -- km from APU, e.g. 10.1
  PRIMARY KEY (`stationID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- User
-- ---------------------------------------------------------------------
CREATE TABLE `user` (
  `userID`             VARCHAR(8)    NOT NULL,       -- TPnnnnnn
  `name`               VARCHAR(30)   NOT NULL,
  `gender`             ENUM('Male','Female') NOT NULL,
  `phoneNumber`        VARCHAR(13)   NOT NULL,
  `dob`                DATE          NOT NULL,
  `password`           VARCHAR(255)  NOT NULL,       -- password_hash()
  `role`               ENUM('Admin','Analytic','Driver','Passenger') NOT NULL,
  `profilePicturePath` VARCHAR(255)  NULL,
  `status`             ENUM('Active','Suspended') NOT NULL DEFAULT 'Active',
  `stationID`          VARCHAR(4)    NOT NULL,
  `travelDuration`     INT(3)        NULL,
  PRIMARY KEY (`userID`),
  FOREIGN KEY (`stationID`) REFERENCES `station`(`stationID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Driver (1:1 with User)
-- ---------------------------------------------------------------------
CREATE TABLE `driver` (
  `userID`                 VARCHAR(8)    NOT NULL,
  `carPlateNumber`         VARCHAR(13)   NOT NULL,
  `carImagePath`           VARCHAR(255)  NOT NULL,
  `driverLicenseImagePath` VARCHAR(255)  NOT NULL,
  `verifyStatus`           ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `verifyReason`           VARCHAR(100)  NULL,
  `verifiedDate`           DATE          NULL,
  `maxSeat`                INT(2)        NOT NULL,
  `preferredPrice`         DECIMAL(5,2)  NULL,
  PRIMARY KEY (`userID`),
  UNIQUE (`carPlateNumber`),
  FOREIGN KEY (`userID`) REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Ride
-- ---------------------------------------------------------------------
CREATE TABLE `ride` (
  `rideID`            VARCHAR(9)   NOT NULL,         -- RDnnnnnnn
  `driverID`          VARCHAR(8)   NOT NULL,
  `departureDate`     DATE         NOT NULL,
  `arrivalLeavingTime` TIME        NOT NULL,
  `direction`         ENUM('To','From') NOT NULL,
  `stationID`         VARCHAR(4)   NOT NULL,
  PRIMARY KEY (`rideID`),
  FOREIGN KEY (`driverID`)  REFERENCES `user`(`userID`),
  FOREIGN KEY (`stationID`) REFERENCES `station`(`stationID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Booking
-- ---------------------------------------------------------------------
CREATE TABLE `booking` (
  `bookingID`   VARCHAR(9)  NOT NULL,                -- BKnnnnnnn
  `rideID`      VARCHAR(9)  NOT NULL,
  `passengerID` VARCHAR(8)  NOT NULL,
  `status`      ENUM('Pending','Confirmed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  PRIMARY KEY (`bookingID`),
  FOREIGN KEY (`rideID`)      REFERENCES `ride`(`rideID`),
  FOREIGN KEY (`passengerID`) REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Rating
-- ---------------------------------------------------------------------
CREATE TABLE `rating` (
  `ratingID`    VARCHAR(8)    NOT NULL,              -- Rnnnnnnn
  `bookingID`   VARCHAR(9)    NOT NULL,
  `stars`       DECIMAL(2,1)  NOT NULL,
  `type`        ENUM('Review','Report') NOT NULL,
  `description` VARCHAR(150)  NULL,
  `raterRole`   ENUM('Driver','Passenger') NOT NULL,
  `status`      ENUM('Warn','Suspend','Reviewed') NULL,  -- Report only
  PRIMARY KEY (`ratingID`),
  FOREIGN KEY (`bookingID`) REFERENCES `booking`(`bookingID`),
  CHECK (`stars` BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Timetable
-- ---------------------------------------------------------------------
CREATE TABLE `timetable` (
  `timetableID` VARCHAR(8)  NOT NULL,                -- Tnnnnnnn
  `userID`      VARCHAR(8)  NOT NULL,
  `day`         ENUM('Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
  `startTime`   TIME        NULL,
  `endTime`     TIME        NULL,
  PRIMARY KEY (`timetableID`),
  FOREIGN KEY (`userID`) REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Notification
-- ---------------------------------------------------------------------
CREATE TABLE `notification` (
  `notificationID` VARCHAR(8)    NOT NULL,           -- Nnnnnnnn
  `topic`          VARCHAR(30)   NOT NULL,
  `description`    VARCHAR(150)  NOT NULL,
  `publishedDate`  DATE          NOT NULL,
  `target`         ENUM('All','Driver','Passenger','Analytic') NULL,
  `userID`         VARCHAR(8)    NULL,               -- used when target is NULL
  PRIMARY KEY (`notificationID`),
  FOREIGN KEY (`userID`) REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Loyal
-- ---------------------------------------------------------------------
CREATE TABLE `loyal` (
  `loyalID`     VARCHAR(8)  NOT NULL,                -- Lnnnnnnn
  `driverID`    VARCHAR(8)  NOT NULL,
  `passengerID` VARCHAR(8)  NOT NULL,
  `day`         ENUM('Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
  `time`        TIME        NOT NULL,
  `direction`   ENUM('To','From') NOT NULL,
  `status`      ENUM('Ongoing','Cancelled','Pending') NOT NULL DEFAULT 'Pending',
  PRIMARY KEY (`loyalID`),
  FOREIGN KEY (`driverID`)    REFERENCES `user`(`userID`),
  FOREIGN KEY (`passengerID`) REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Badge
-- ---------------------------------------------------------------------
CREATE TABLE `badge` (
  `badgeID`     VARCHAR(4)    NOT NULL,              -- Bnnn
  `name`        VARCHAR(30)   NOT NULL,
  `description` VARCHAR(150)  NOT NULL,
  `role`        ENUM('All','Driver','Passenger') NOT NULL,
  `type`        ENUM('Rides','CO2','Passengers','FullRide','FullWeek','Challenges','Challenge') NOT NULL DEFAULT 'Challenge',
  `iconPath`    VARCHAR(255)  NOT NULL,
  `target`      INT           NOT NULL,
  PRIMARY KEY (`badgeID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Challenge (each challenge rewards one badge)
-- ---------------------------------------------------------------------
CREATE TABLE `challenge` (
  `challengeID` VARCHAR(5)    NOT NULL,              -- Cnnnn
  `name`        VARCHAR(30)   NOT NULL,
  `description` VARCHAR(150)  NOT NULL,
  `target`      INT           NOT NULL,              -- total CO2 (kg)
  `startDate`   DATETIME      NOT NULL,
  `endDate`     DATETIME      NOT NULL,
  `badgeID`     VARCHAR(4)    NOT NULL,
  PRIMARY KEY (`challengeID`),
  UNIQUE (`badgeID`),
  FOREIGN KEY (`badgeID`) REFERENCES `badge`(`badgeID`),
  CHECK (`endDate` > `startDate`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- User-Badge Bridge
-- ---------------------------------------------------------------------
CREATE TABLE `user_badge` (
  `collectedID`  VARCHAR(10)  NOT NULL,              -- CBnnnnnnnn
  `userID`       VARCHAR(8)   NOT NULL,
  `badgeID`      VARCHAR(4)   NOT NULL,
  `achievedDate` DATETIME     NOT NULL,
  PRIMARY KEY (`collectedID`),
  UNIQUE (`userID`, `badgeID`),
  FOREIGN KEY (`userID`)  REFERENCES `user`(`userID`),
  FOREIGN KEY (`badgeID`) REFERENCES `badge`(`badgeID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Challenger (users who joined a challenge)
-- ---------------------------------------------------------------------
CREATE TABLE `challenger` (
  `challengerID` VARCHAR(10)  NOT NULL,              -- CRnnnnnnnn
  `challengeID`  VARCHAR(5)   NOT NULL,
  `userID`       VARCHAR(8)   NOT NULL,
  PRIMARY KEY (`challengerID`),
  UNIQUE (`challengeID`, `userID`),
  FOREIGN KEY (`challengeID`) REFERENCES `challenge`(`challengeID`),
  FOREIGN KEY (`userID`)      REFERENCES `user`(`userID`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Setting (single row)
-- ---------------------------------------------------------------------
CREATE TABLE `setting` (
  `settingID`           VARCHAR(5)    NOT NULL,      -- SETnn
  `petrolPricePerLitre` DECIMAL(4,2)  NOT NULL,
  `fuelUseLPer100km`    DECIMAL(4,2)  NOT NULL,
  `co2KgPerKm`          DECIMAL(4,3)  NOT NULL,
  PRIMARY KEY (`settingID`)
) ENGINE=InnoDB;

-- =====================================================================
-- TEST DATA (v3)
-- Every date is worked out from TODAY when you import, so the data is
-- always "fresh": last weeks = history, this week, next week = bookings.
--
-- Password for every account: test1234
--
--   Driver     TP000020  Daniel Chong   approved, Sri Petaling, 4 seats   <- main test driver
--   Driver     TP000021  Siti Nurhaliza approved, Puchong Jaya, 3 seats
--   Driver     TP000022  Raj Kumar      approved but SUSPENDED (cannot log in)
--   Driver     TP000023  Emily Goh      verification PENDING
--   Driver     TP000024  Hafiz Rahman   verification REJECTED
--   Passenger  TP000001  Nur Aisyah     Sri Petaling   <- main test passenger
--   Passenger  TP000002  Kevin Tan      SUSPENDED
--   Passenger  TP000003-009             other passengers
--   Admin      TP000010  Admin Wong
--   Analytic   TP000011  Analytic Lim
-- =====================================================================

SET @pw = '$2y$10$WnD7BKU.wXNO0F9.sYqSVefhpFNa.9AI/ywQjMJHr1cn9/mdeLxJC';

INSERT INTO `setting` (`settingID`, `petrolPricePerLitre`, `fuelUseLPer100km`, `co2KgPerKm`)
VALUES ('SET01', 2.05, 7.00, 0.171);

INSERT INTO `station` (`stationID`, `stationName`, `distance`) VALUES
('S001', 'Bukit Jalil',           1.5),
('S002', 'Pavilion Bukit Jalil',  2.8),
('S003', 'Sri Petaling',          4.5),
('S004', 'Puchong Jaya',          9.0),
('S005', 'Bandar Kinrara',        7.5),
('S006', 'Seri Kembangan',        9.5),
('S007', 'Sunway',               14.0),
('S008', 'Cheras',               12.5),
('S009', 'Mid Valley',           15.0),
('S010', 'Kajang',               21.0);

INSERT INTO `user`
(`userID`, `name`, `gender`, `phoneNumber`, `dob`, `password`, `role`, `profilePicturePath`, `status`, `stationID`) VALUES
('TP000010', 'Admin Wong',     'Female', '0121000010', '2003-03-15', @pw, 'Admin',     NULL, 'Active',    'S001'),
('TP000011', 'Analytic Lim',   'Male',   '0121000011', '2003-07-21', @pw, 'Analytic',  NULL, 'Active',    'S001'),
('TP000001', 'Nur Aisyah',     'Female', '0121000001', '2005-01-10', @pw, 'Passenger', NULL, 'Active',    'S003'),
('TP000002', 'Kevin Tan',      'Male',   '0121000002', '2004-05-22', @pw, 'Passenger', NULL, 'Suspended', 'S004'),
('TP000003', 'Priya Devi',     'Female', '0121000003', '2005-09-03', @pw, 'Passenger', NULL, 'Active',    'S003'),
('TP000004', 'Ahmad Faris',    'Male',   '0121000004', '2004-11-30', @pw, 'Passenger', NULL, 'Active',    'S004'),
('TP000005', 'Chloe Lee',      'Female', '0121000005', '2006-02-14', @pw, 'Passenger', NULL, 'Active',    'S003'),
('TP000006', 'Marcus Ng',      'Male',   '0121000006', '2005-06-18', @pw, 'Passenger', NULL, 'Active',    'S003'),
('TP000007', 'Aina Sofea',     'Female', '0121000007', '2005-12-01', @pw, 'Passenger', NULL, 'Active',    'S004'),
('TP000008', 'Jason Lim',      'Male',   '0121000008', '2004-08-25', @pw, 'Passenger', NULL, 'Active',    'S004'),
('TP000009', 'Farah Iman',     'Female', '0121000009', '2005-04-02', @pw, 'Passenger', NULL, 'Active',    'S003'),
('TP000020', 'Daniel Chong',   'Male',   '0121000020', '2003-08-08', @pw, 'Driver',    NULL, 'Active',    'S003'),
('TP000021', 'Siti Nurhaliza', 'Female', '0121000021', '2002-12-19', @pw, 'Driver',    NULL, 'Active',    'S004'),
('TP000022', 'Raj Kumar',      'Male',   '0121000022', '2003-04-27', @pw, 'Driver',    NULL, 'Suspended', 'S006'),
('TP000023', 'Emily Goh',      'Female', '0121000023', '2004-06-16', @pw, 'Driver',    NULL, 'Active',    'S002'),
('TP000024', 'Hafiz Rahman',   'Male',   '0121000024', '2004-10-05', @pw, 'Driver',    NULL, 'Active',    'S009');

INSERT INTO `driver`
(`userID`, `carPlateNumber`, `carImagePath`, `driverLicenseImagePath`, `verifyStatus`, `verifyReason`, `verifiedDate`, `maxSeat`, `preferredPrice`) VALUES
('TP000020', 'WXY 1234', 'assets/cars/TP000020.jpg', 'assets/licences/TP000020.jpg', 'Approved', NULL,                          CURDATE() - INTERVAL 70 DAY, 4, 0.70),
('TP000021', 'VBA 5678', 'assets/cars/TP000021.jpg', 'assets/licences/TP000021.jpg', 'Approved', NULL,                          CURDATE() - INTERVAL 60 DAY, 3, 1.20),
('TP000022', 'BNM 9012', 'assets/cars/TP000022.jpg', 'assets/licences/TP000022.jpg', 'Approved', NULL,                          CURDATE() - INTERVAL 60 DAY, 4, NULL),
('TP000023', 'PKR 3456', 'assets/cars/TP000023.jpg', 'assets/licences/TP000023.jpg', 'Pending',  NULL,                          NULL,                        3, NULL),
('TP000024', 'JQT 7890', 'assets/cars/TP000024.jpg', 'assets/licences/TP000024.jpg', 'Rejected', 'Licence photo is not clear.', CURDATE() - INTERVAL 20 DAY, 4, NULL);

SET @thisMon = CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY;
SET @nextMon = @thisMon + INTERVAL 7 DAY;

INSERT INTO `ride` (`rideID`, `driverID`, `departureDate`, `arrivalLeavingTime`, `direction`, `stationID`) VALUES
-- Daniel, 8 weeks ago
('RD0000001', 'TP000020', @thisMon - INTERVAL 56 DAY, '08:00:00', 'To', 'S003'),
('RD0000002', 'TP000020', @thisMon - INTERVAL 54 DAY, '17:30:00', 'From', 'S003'),
('RD0000003', 'TP000020', @thisMon - INTERVAL 52 DAY, '08:30:00', 'To', 'S003'),
-- Daniel, 5 weeks ago
('RD0000004', 'TP000020', @thisMon - INTERVAL 35 DAY, '08:00:00', 'To', 'S003'),
('RD0000005', 'TP000020', @thisMon - INTERVAL 33 DAY, '10:45:00', 'To', 'S003'),
('RD0000006', 'TP000020', @thisMon - INTERVAL 31 DAY, '08:30:00', 'To', 'S003'),
-- Daniel, 2 weeks ago: Mon-Fri every day (Week Warrior), Mon FULL
('RD0000007', 'TP000020', @thisMon - INTERVAL 14 DAY, '08:00:00', 'To', 'S003'),
('RD0000008', 'TP000020', @thisMon - INTERVAL 14 DAY, '17:30:00', 'From', 'S003'),
('RD0000009', 'TP000020', @thisMon - INTERVAL 13 DAY, '08:15:00', 'To', 'S003'),
('RD0000010', 'TP000020', @thisMon - INTERVAL 12 DAY, '10:45:00', 'To', 'S003'),
('RD0000011', 'TP000020', @thisMon - INTERVAL 11 DAY, '08:15:00', 'To', 'S003'),
('RD0000012', 'TP000020', @thisMon - INTERVAL 10 DAY, '08:30:00', 'To', 'S003'),
-- Daniel, last week
('RD0000013', 'TP000020', @thisMon - INTERVAL 6 DAY, '08:15:00', 'To', 'S003'),
('RD0000014', 'TP000020', @thisMon - INTERVAL 4 DAY, '08:00:00', 'To', 'S003'),
-- Daniel, THIS week (past or future depending on today)
('RD0000015', 'TP000020', @thisMon, '08:00:00', 'To', 'S003'),
('RD0000016', 'TP000020', @thisMon + INTERVAL 2 DAY, '10:45:00', 'To', 'S003'),
('RD0000017', 'TP000020', @thisMon + INTERVAL 4 DAY, '08:30:00', 'To', 'S003'),
-- Daniel, NEXT week: Mon 08:00 FULL + 1 pending (Accept disabled)
('RD0000018', 'TP000020', @nextMon, '08:00:00', 'To', 'S003'),
('RD0000019', 'TP000020', @nextMon, '17:30:00', 'From', 'S003'),
('RD0000020', 'TP000020', @nextMon + INTERVAL 2 DAY, '10:45:00', 'To', 'S003'),
('RD0000021', 'TP000020', @nextMon + INTERVAL 3 DAY, '08:15:00', 'To', 'S003'),
('RD0000022', 'TP000020', @nextMon + INTERVAL 4 DAY, '08:30:00', 'To', 'S003'),
-- Siti
('RD0000023', 'TP000021', @thisMon - INTERVAL 40 DAY, '08:15:00', 'To', 'S004'),
('RD0000024', 'TP000021', @thisMon - INTERVAL 20 DAY, '08:15:00', 'To', 'S004'),
('RD0000025', 'TP000021', @thisMon - INTERVAL 5 DAY, '17:00:00', 'From', 'S004'),
('RD0000026', 'TP000021', @thisMon + INTERVAL 1 DAY, '08:15:00', 'To', 'S004'),
('RD0000027', 'TP000021', @nextMon + INTERVAL 1 DAY, '08:15:00', 'To', 'S004'),
('RD0000028', 'TP000021', @nextMon + INTERVAL 3 DAY, '13:00:00', 'From', 'S004'),
-- Raj (suspended), Emily & Hafiz have no rides
('RD0000029', 'TP000022', @thisMon - INTERVAL 45 DAY, '08:00:00', 'To', 'S006');

INSERT INTO `booking` (`bookingID`, `rideID`, `passengerID`, `status`) VALUES
('BK0000001', 'RD0000001', 'TP000001', 'Confirmed'),
('BK0000002', 'RD0000001', 'TP000003', 'Confirmed'),
('BK0000003', 'RD0000002', 'TP000001', 'Confirmed'),
('BK0000004', 'RD0000003', 'TP000005', 'Confirmed'),
('BK0000005', 'RD0000003', 'TP000006', 'Confirmed'),
('BK0000006', 'RD0000004', 'TP000001', 'Confirmed'),
('BK0000007', 'RD0000004', 'TP000003', 'Confirmed'),
('BK0000008', 'RD0000004', 'TP000005', 'Confirmed'),
('BK0000009', 'RD0000005', 'TP000001', 'Confirmed'),
('BK0000010', 'RD0000006', 'TP000006', 'Confirmed'),
('BK0000011', 'RD0000006', 'TP000009', 'Confirmed'),
('BK0000012', 'RD0000007', 'TP000001', 'Confirmed'),
('BK0000013', 'RD0000007', 'TP000003', 'Confirmed'),
('BK0000014', 'RD0000007', 'TP000005', 'Confirmed'),
('BK0000015', 'RD0000007', 'TP000006', 'Confirmed'),
('BK0000016', 'RD0000008', 'TP000001', 'Confirmed'),
('BK0000017', 'RD0000008', 'TP000003', 'Confirmed'),
('BK0000018', 'RD0000008', 'TP000005', 'Confirmed'),
('BK0000019', 'RD0000008', 'TP000009', 'Confirmed'),
('BK0000020', 'RD0000009', 'TP000003', 'Confirmed'),
('BK0000021', 'RD0000009', 'TP000009', 'Rejected'),
('BK0000022', 'RD0000010', 'TP000001', 'Confirmed'),
('BK0000023', 'RD0000010', 'TP000006', 'Confirmed'),
('BK0000024', 'RD0000011', 'TP000005', 'Confirmed'),
('BK0000025', 'RD0000012', 'TP000001', 'Confirmed'),
('BK0000026', 'RD0000012', 'TP000006', 'Confirmed'),
('BK0000027', 'RD0000012', 'TP000009', 'Confirmed'),
('BK0000028', 'RD0000013', 'TP000003', 'Confirmed'),
('BK0000029', 'RD0000013', 'TP000006', 'Cancelled'),
('BK0000030', 'RD0000014', 'TP000001', 'Confirmed'),
('BK0000031', 'RD0000014', 'TP000005', 'Confirmed'),
('BK0000032', 'RD0000015', 'TP000001', 'Confirmed'),
('BK0000033', 'RD0000015', 'TP000003', 'Confirmed'),
('BK0000034', 'RD0000016', 'TP000001', 'Confirmed'),
('BK0000035', 'RD0000016', 'TP000006', 'Confirmed'),
('BK0000036', 'RD0000017', 'TP000009', 'Confirmed'),
('BK0000037', 'RD0000018', 'TP000001', 'Confirmed'),
('BK0000038', 'RD0000018', 'TP000003', 'Confirmed'),
('BK0000039', 'RD0000018', 'TP000005', 'Confirmed'),
('BK0000040', 'RD0000018', 'TP000006', 'Confirmed'),
('BK0000041', 'RD0000018', 'TP000009', 'Pending'),
('BK0000042', 'RD0000019', 'TP000001', 'Confirmed'),
('BK0000043', 'RD0000019', 'TP000005', 'Pending'),
('BK0000044', 'RD0000020', 'TP000001', 'Pending'),
('BK0000045', 'RD0000020', 'TP000003', 'Pending'),
('BK0000046', 'RD0000020', 'TP000006', 'Pending'),
('BK0000047', 'RD0000022', 'TP000005', 'Rejected'),
('BK0000048', 'RD0000022', 'TP000003', 'Cancelled'),
('BK0000049', 'RD0000023', 'TP000004', 'Confirmed'),
('BK0000050', 'RD0000023', 'TP000007', 'Confirmed'),
('BK0000051', 'RD0000023', 'TP000008', 'Confirmed'),
('BK0000052', 'RD0000024', 'TP000004', 'Confirmed'),
('BK0000053', 'RD0000024', 'TP000007', 'Confirmed'),
('BK0000054', 'RD0000025', 'TP000007', 'Confirmed'),
('BK0000055', 'RD0000025', 'TP000008', 'Confirmed'),
('BK0000056', 'RD0000026', 'TP000004', 'Confirmed'),
('BK0000057', 'RD0000027', 'TP000004', 'Confirmed'),
('BK0000058', 'RD0000027', 'TP000008', 'Pending'),
('BK0000059', 'RD0000028', 'TP000007', 'Pending');

INSERT INTO `rating` (`ratingID`, `bookingID`, `stars`, `type`, `description`, `raterRole`, `status`) VALUES
('R0000001', 'BK0000001', 5.0, 'Review', 'Very punctual, smooth drive.',        'Passenger', NULL),
('R0000002', 'BK0000002', 4.5, 'Review', 'Friendly driver.',                    'Passenger', NULL),
('R0000003', 'BK0000006', 2.0, 'Report', 'Driver arrived 20 minutes late.',     'Passenger', NULL),
('R0000004', 'BK0000007', 1.0, 'Report', 'Passenger did not show up.',          'Driver',    'Warn'),
('R0000005', 'BK0000012', 5.0, 'Review', 'Great music, on time.',               'Passenger', NULL),
('R0000006', 'BK0000013', 4.0, 'Review', NULL,                                  'Passenger', NULL),
('R0000007', 'BK0000014', 5.0, 'Review', 'Polite passenger.',                   'Driver',    NULL),
('R0000008', 'BK0000049', 4.0, 'Review', 'Comfortable car.',                    'Passenger', NULL),
('R0000009', 'BK0000050', 3.5, 'Review', 'Okay ride, a bit rushed.',            'Passenger', NULL),
('R0000010', 'BK0000052', 1.5, 'Report', 'Driver was using the phone while driving.', 'Passenger', 'Reviewed');

INSERT INTO `timetable` (`timetableID`, `userID`, `day`, `startTime`, `endTime`) VALUES
('T0000001', 'TP000020', 'Monday',    '08:30:00', '17:00:00'),
('T0000002', 'TP000020', 'Wednesday', '11:15:00', '16:30:00'),
('T0000003', 'TP000020', 'Thursday',  '08:45:00', '12:00:00'),
('T0000004', 'TP000020', 'Friday',    '09:00:00', '13:00:00'),
('T0000005', 'TP000021', 'Tuesday',   '08:45:00', '15:00:00'),
('T0000006', 'TP000021', 'Thursday',  '13:30:00', '17:30:00'),
('T0000007', 'TP000001', 'Monday',    '08:30:00', '17:30:00'),
('T0000008', 'TP000001', 'Wednesday', '10:45:00', NULL),
('T0000009', 'TP000004', 'Tuesday',   '08:45:00', '15:00:00'),
('T0000010', 'TP000003', 'Friday',    '09:00:00', '12:00:00');

INSERT INTO `notification` (`notificationID`, `topic`, `description`, `publishedDate`, `target`, `userID`) VALUES
('N0000001', 'Welcome',            'Welcome to CPU - Carpooling University!',                CURDATE() - INTERVAL 60 DAY, 'All',       NULL),
('N0000002', 'New station',        'Kajang is now available as a station.',                  CURDATE() - INTERVAL 30 DAY, 'All',       NULL),
('N0000003', 'Challenge started',  'Car-free Fortnight has started. Join now!',              CURDATE() - INTERVAL 7 DAY,  'All',       NULL),
('N0000004', 'Driver reminder',    'Add your rides for next week by Saturday 11:59 PM.',     CURDATE() - INTERVAL 3 DAY,  'Driver',    NULL),
('N0000005', 'Booking window',     'Next week bookings are open until Saturday 11:59 PM.',   CURDATE() - INTERVAL 3 DAY,  'Passenger', NULL),
('N0000006', 'Report outcome',     'A report about a no-show has been reviewed.',            CURDATE() - INTERVAL 30 DAY, NULL,        'TP000003'),
('N0000007', 'Booking accepted',   'Your ride on next Monday 08:00 is confirmed.',           CURDATE() - INTERVAL 1 DAY,  NULL,        'TP000001'),
('N0000008', 'Verification',       'Your licence photo is not clear. Please re-upload.',     CURDATE() - INTERVAL 20 DAY, NULL,        'TP000024'),
('N0000009', 'Analytics',          'Monthly report is ready to generate.',                   CURDATE() - INTERVAL 1 DAY,  'Analytic',  NULL),
('N0000010', 'Booking cancelled',  'Daniel cancelled your Friday ride next week.',           CURDATE(),                   NULL,        'TP000003'),
('N0000011', 'Upcoming challenge', 'Green New Year starts soon. Get ready!',                 CURDATE(),                   'All',       NULL);

INSERT INTO `loyal` (`loyalID`, `driverID`, `passengerID`, `day`, `time`, `direction`, `status`) VALUES
('L0000001', 'TP000020', 'TP000001', 'Monday',    '08:00:00', 'To',   'Ongoing'),
('L0000002', 'TP000020', 'TP000006', 'Friday',    '08:30:00', 'To',   'Pending'),
('L0000003', 'TP000020', 'TP000009', 'Wednesday', '10:45:00', 'To',   'Pending'),
('L0000004', 'TP000020', 'TP000003', 'Monday',    '17:30:00', 'From', 'Cancelled'),
('L0000005', 'TP000021', 'TP000007', 'Tuesday',   '08:15:00', 'To',   'Ongoing'),
('L0000006', 'TP000021', 'TP000008', 'Thursday',  '13:00:00', 'From', 'Pending');

INSERT INTO `badge` (`badgeID`, `name`, `description`, `role`, `type`, `iconPath`, `target`) VALUES
('B001', 'First Ride',         'Complete your first carpool ride.',                        'All',    'Rides',      'B001.png', 1),
('B002', 'Regular',            'Complete 10 carpool rides.',                               'All',    'Rides',      'B002.png', 10),
('B003', 'Road Veteran',       'Complete 50 carpool rides.',                               'All',    'Rides',      'B003.png', 50),
('B004', 'Seedling',           'Save 5 kg of CO2.',                                        'All',    'CO2',        'B004.png', 5),
('B005', 'Car-free Fortnight', 'Reward for the Car-free Fortnight.',                       'All',    'Challenge',  'B005.png', 1),
('B006', 'October Saver',      'Reward for the October Saver challenge.',                  'All',    'Challenge',  'B006.png', 1),
('B007', 'Tree Hugger',        'Save 25 kg of CO2.',                                       'All',    'CO2',        'B007.png', 25),
('B008', 'Climate Hero',       'Save 100 kg of CO2.',                                      'All',    'CO2',        'B008.png', 100),
('B009', 'Seat Sharer',        'Carry 20 passengers in total.',                            'Driver', 'Passengers', 'B009.png', 20),
('B010', 'Full House',         'Complete 5 rides with every seat filled.',                 'Driver', 'FullRide',   'B010.png', 5),
('B011', 'Week Warrior',       'Carpool on all 5 weekdays (Monday to Friday) in one week.','All',    'FullWeek',   'B011.png', 1),
('B012', 'Team Player',        'Join 3 challenges.',                                       'All',    'Challenges', 'B012.png', 3),
('B013', 'Green New Year',     'Reward for the Green New Year challenge.',                 'All',    'Challenge',  'B013.png', 1);

INSERT INTO `challenge` (`challengeID`, `name`, `description`, `target`, `startDate`, `endDate`, `badgeID`) VALUES
('C0001', 'October Saver',      'Save 8 kg of CO2 together.',              8,
          @thisMon - INTERVAL 60 DAY, @thisMon - INTERVAL 30 DAY, 'B006'),
('C0002', 'Car-free Fortnight', 'Save 100 kg of CO2 together in 3 weeks.', 100,
          @thisMon - INTERVAL 7 DAY,  @thisMon + INTERVAL 14 DAY, 'B005'),
('C0003', 'Green New Year',     'Save 80 kg of CO2 together.',             80,
          @thisMon + INTERVAL 21 DAY, @thisMon + INTERVAL 49 DAY, 'B013');

INSERT INTO `challenger` (`challengerID`, `challengeID`, `userID`) VALUES
('CR00000001', 'C0001', 'TP000020'),
('CR00000002', 'C0001', 'TP000003'),
('CR00000003', 'C0001', 'TP000001'),
('CR00000004', 'C0002', 'TP000020'),
('CR00000005', 'C0002', 'TP000001'),
('CR00000006', 'C0002', 'TP000021');

INSERT INTO `user_badge` (`collectedID`, `userID`, `badgeID`, `achievedDate`) VALUES
('CB00000001', 'TP000020', 'B001', TIMESTAMP(@thisMon - INTERVAL 56 DAY, '09:00:00')),
('CB00000002', 'TP000001', 'B001', TIMESTAMP(@thisMon - INTERVAL 56 DAY, '09:00:00')),
('CB00000003', 'TP000003', 'B001', TIMESTAMP(@thisMon - INTERVAL 56 DAY, '09:00:00')),
('CB00000004', 'TP000020', 'B006', TIMESTAMP(@thisMon - INTERVAL 30 DAY, '00:00:00')),
('CB00000005', 'TP000003', 'B006', TIMESTAMP(@thisMon - INTERVAL 30 DAY, '00:00:00')),
('CB00000006', 'TP000001', 'B006', TIMESTAMP(@thisMon - INTERVAL 30 DAY, '00:00:00')),
('CB00000007', 'TP000021', 'B001', TIMESTAMP(@thisMon - INTERVAL 40 DAY, '09:00:00'));

-- =====================================================================
-- WHAT YOU SHOULD SEE (dates move with today)
-- Daniel TP000020
--   My Rides      next week Mon 08:00 (FULL 4/4), Mon 17:30, Wed 10:45, Thu 08:15 (empty), Fri 08:30
--                 this week Mon / Wed / Fri, plus 14 past rides for history
--   Requests      5 pending: 1 on the FULL ride (Accept disabled), 1 on Mon 17:30, 3 on Wed
--                 2 pending loyal requests (Farah Wednesday, Marcus Friday)
--   Challenges    current "Car-free Fortnight" (joined), upcoming "Green New Year",
--                 past "October Saver" (badge already won); Week Warrior unlocks (2 weeks ago Mon-Fri)
--   Leaderboard   Daniel #1
-- Nur Aisyah TP000001  main passenger: bookings every week, loyal Monday ride, timetable, notifications
-- Siti TP000021       second driver: 1 FULL past ride (3 seats), 2 pending requests, 1 pending loyal
-- =====================================================================

-- ---------------------------------------------------------------------
-- Presentation data (Daniel TP000020: rides + bookings, running challenge)
-- ---------------------------------------------------------------------

SET @mon = CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY;

DELETE FROM rating WHERE bookingID IN (SELECT bookingID FROM booking WHERE rideID IN (SELECT rideID FROM ride WHERE driverID = 'TP000020' AND departureDate >= @mon - INTERVAL 14 DAY));
DELETE FROM booking WHERE rideID IN (SELECT rideID FROM ride WHERE driverID = 'TP000020' AND departureDate >= @mon - INTERVAL 14 DAY);
DELETE FROM ride WHERE driverID = 'TP000020' AND departureDate >= @mon - INTERVAL 14 DAY;
DELETE FROM booking WHERE bookingID BETWEEN 'BK0000901' AND 'BK0000999';
DELETE FROM ride WHERE rideID BETWEEN 'RD0000901' AND 'RD0000999';

UPDATE challenge
SET startDate = @mon - INTERVAL 14 DAY,
    endDate   = @mon + INTERVAL 21 DAY
WHERE challengeID = 'C0002';

UPDATE challenge
SET startDate = @mon + INTERVAL 28 DAY,
    endDate   = @mon + INTERVAL 56 DAY
WHERE challengeID = 'C0003';

INSERT INTO ride (rideID, driverID, departureDate, arrivalLeavingTime, direction, stationID) VALUES
('RD0000901', 'TP000020', @mon - INTERVAL 14 DAY, '08:00:00', 'To',   'S003'),
('RD0000902', 'TP000020', @mon - INTERVAL 14 DAY, '17:30:00', 'From', 'S003'),
('RD0000903', 'TP000020', @mon - INTERVAL 12 DAY, '10:45:00', 'To',   'S003'),
('RD0000904', 'TP000020', @mon - INTERVAL 10 DAY, '08:30:00', 'To',   'S003'),
('RD0000905', 'TP000020', @mon - INTERVAL 7 DAY,  '08:00:00', 'To',   'S003'),
('RD0000906', 'TP000020', @mon - INTERVAL 6 DAY,  '08:00:00', 'To',   'S003'),
('RD0000907', 'TP000020', @mon - INTERVAL 5 DAY,  '10:45:00', 'To',   'S003'),
('RD0000908', 'TP000020', @mon - INTERVAL 4 DAY,  '08:15:00', 'To',   'S003'),
('RD0000909', 'TP000020', @mon - INTERVAL 3 DAY,  '08:30:00', 'To',   'S003'),
('RD0000910', 'TP000020', @mon - INTERVAL 3 DAY,  '13:00:00', 'From', 'S003'),
('RD0000915', 'TP000020', @mon,                   '08:00:00', 'To',   'S003'),
('RD0000916', 'TP000020', @mon + INTERVAL 2 DAY,  '10:45:00', 'To',   'S003'),
('RD0000917', 'TP000020', @mon + INTERVAL 3 DAY,  '12:00:00', 'From', 'S003'),
('RD0000918', 'TP000020', @mon + INTERVAL 4 DAY,  '08:30:00', 'To',   'S003'),
('RD0000911', 'TP000020', @mon + INTERVAL 7 DAY,  '08:00:00', 'To',   'S003'),
('RD0000912', 'TP000020', @mon + INTERVAL 9 DAY,  '10:45:00', 'To',   'S003'),
('RD0000913', 'TP000020', @mon + INTERVAL 10 DAY, '12:00:00', 'From', 'S003'),
('RD0000914', 'TP000020', @mon + INTERVAL 11 DAY, '08:30:00', 'To',   'S003');

INSERT INTO booking (bookingID, rideID, passengerID, status) VALUES
('BK0000901', 'RD0000901', 'TP000001', 'Confirmed'),
('BK0000902', 'RD0000901', 'TP000003', 'Confirmed'),
('BK0000903', 'RD0000901', 'TP000005', 'Confirmed'),
('BK0000904', 'RD0000902', 'TP000001', 'Confirmed'),
('BK0000905', 'RD0000902', 'TP000006', 'Confirmed'),
('BK0000906', 'RD0000903', 'TP000009', 'Confirmed'),
('BK0000907', 'RD0000903', 'TP000001', 'Confirmed'),
('BK0000908', 'RD0000904', 'TP000003', 'Confirmed'),
('BK0000909', 'RD0000904', 'TP000005', 'Confirmed'),
('BK0000910', 'RD0000904', 'TP000006', 'Confirmed'),
('BK0000911', 'RD0000904', 'TP000009', 'Confirmed'),
('BK0000912', 'RD0000905', 'TP000001', 'Confirmed'),
('BK0000913', 'RD0000905', 'TP000003', 'Confirmed'),
('BK0000914', 'RD0000905', 'TP000005', 'Confirmed'),
('BK0000915', 'RD0000905', 'TP000006', 'Confirmed'),
('BK0000916', 'RD0000906', 'TP000003', 'Confirmed'),
('BK0000917', 'RD0000906', 'TP000009', 'Confirmed'),
('BK0000918', 'RD0000907', 'TP000001', 'Confirmed'),
('BK0000919', 'RD0000907', 'TP000005', 'Confirmed'),
('BK0000920', 'RD0000907', 'TP000006', 'Confirmed'),
('BK0000921', 'RD0000907', 'TP000009', 'Confirmed'),
('BK0000922', 'RD0000908', 'TP000003', 'Confirmed'),
('BK0000923', 'RD0000908', 'TP000006', 'Confirmed'),
('BK0000924', 'RD0000909', 'TP000001', 'Confirmed'),
('BK0000925', 'RD0000909', 'TP000003', 'Confirmed'),
('BK0000926', 'RD0000909', 'TP000005', 'Confirmed'),
('BK0000927', 'RD0000909', 'TP000009', 'Confirmed'),
('BK0000928', 'RD0000910', 'TP000006', 'Confirmed'),
('BK0000929', 'RD0000910', 'TP000002', 'Rejected'),
('BK0000930', 'RD0000911', 'TP000001', 'Confirmed'),
('BK0000931', 'RD0000911', 'TP000003', 'Confirmed'),
('BK0000932', 'RD0000911', 'TP000005', 'Pending'),
('BK0000933', 'RD0000911', 'TP000006', 'Pending'),
('BK0000934', 'RD0000912', 'TP000009', 'Pending'),
('BK0000935', 'RD0000913', 'TP000003', 'Confirmed'),
('BK0000936', 'RD0000913', 'TP000001', 'Pending'),
('BK0000937', 'RD0000914', 'TP000005', 'Pending'),
('BK0000938', 'RD0000915', 'TP000001', 'Confirmed'),
('BK0000939', 'RD0000915', 'TP000003', 'Confirmed'),
('BK0000940', 'RD0000915', 'TP000009', 'Pending'),
('BK0000941', 'RD0000916', 'TP000001', 'Confirmed'),
('BK0000942', 'RD0000916', 'TP000003', 'Confirmed'),
('BK0000943', 'RD0000916', 'TP000005', 'Confirmed'),
('BK0000944', 'RD0000916', 'TP000006', 'Confirmed'),
('BK0000945', 'RD0000917', 'TP000009', 'Confirmed'),
('BK0000946', 'RD0000918', 'TP000003', 'Confirmed'),
('BK0000947', 'RD0000918', 'TP000005', 'Confirmed'),
('BK0000948', 'RD0000918', 'TP000006', 'Confirmed');
