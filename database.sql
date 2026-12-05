-- Paws & Whiskers Pet Care & Grooming Portal
-- CSC1215 Web Computing Final Project Database Schema

CREATE DATABASE IF NOT EXISTS paws_and_whiskers;
USE paws_and_whiskers;

-- 1. Table: users
CREATE TABLE IF NOT EXISTS users (
    UserID INT AUTO_INCREMENT PRIMARY KEY,
    FullName VARCHAR(100) NOT NULL,
    Email VARCHAR(150) NOT NULL UNIQUE,
    HashedPassword VARCHAR(255) NOT NULL,
    PhoneNumber VARCHAR(20) NOT NULL,
    SystemRole ENUM('Customer', 'Admin') NOT NULL DEFAULT 'Customer'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Table: pets
CREATE TABLE IF NOT EXISTS pets (
    PetID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    PetName VARCHAR(100) NOT NULL,
    AnimalType ENUM('Dog', 'Cat', 'Rabbit') NOT NULL,
    Breed VARCHAR(100) NOT NULL,
    Age VARCHAR(50) NOT NULL,
    PetWeight ENUM('Small', 'Medium', 'Large', 'Giant') NOT NULL DEFAULT 'Small',
    CoatCondition ENUM('Healthy', 'Mild Tangling', 'Severe Matting', 'Sensitive Skin') NOT NULL DEFAULT 'Healthy',
    SpecialMedicalNotes TEXT NULL,
    CONSTRAINT fk_pets_user FOREIGN KEY (UserID) REFERENCES users(UserID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Table: services
CREATE TABLE IF NOT EXISTS services (
    ServiceID INT AUTO_INCREMENT PRIMARY KEY,
    ServiceName VARCHAR(120) NOT NULL,
    ServiceTier ENUM('Bronze', 'Silver', 'Gold') NOT NULL,
    FullDescription TEXT NOT NULL,
    BasePrice DECIMAL(10, 2) NOT NULL,
    ActiveStatus TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Table: appointments
CREATE TABLE IF NOT EXISTS appointments (
    AppointmentID INT AUTO_INCREMENT PRIMARY KEY,
    PetID INT NOT NULL,
    ServiceID INT NOT NULL,
    ChosenGroomerName VARCHAR(100) NOT NULL,
    BookingDate DATE NOT NULL,
    BookingTime TIME NOT NULL,
    TotalCalculatedPrice DECIMAL(10, 2) NOT NULL,
    BookingStatus ENUM('Pending', 'Confirmed', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
    DateCreated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointments_pet FOREIGN KEY (PetID) REFERENCES pets(PetID) ON DELETE CASCADE,
    CONSTRAINT fk_appointments_service FOREIGN KEY (ServiceID) REFERENCES services(ServiceID) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Admin Account (Password: Admin123!)
INSERT INTO users (FullName, Email, HashedPassword, PhoneNumber, SystemRole)
VALUES (
    'Paws & Whiskers Admin',
    'admin@pawsandwhiskers.com',
    '$2y$10$4IdGct9nkmwWrLbLNv1eFOaXaXmwlqeqjFzlxKwtZMcp1S0g38BU6',
    '+60123456789',
    'Admin'
) ON DUPLICATE KEY UPDATE Email = Email;

-- Seed 9 Grooming Services (Matching original frontend petServicesData across Dogs, Cats, Rabbits)
INSERT INTO services (ServiceName, ServiceTier, FullDescription, BasePrice, ActiveStatus) VALUES
('Full Breed-Standard Scissor Styling', 'Gold', 'Precision hand-scissoring tailored to Poodles, Bichons, Terriers, and Shih Tzus, including warm double-wash and fluff blow-dry.', 120.00, 1),
('Feline Calm Hydro-Bath & Blowout', 'Silver', 'Low-noise warm bath using cat-safe botanical shampoo, tear-stain cleansing, ear degreasing, and low-velocity warm air drying.', 95.00, 1),
('Gentle Bunny Brush, Scent-Gland & Nail Care', 'Bronze', '100% dry, stress-free grooming for rabbits. Includes molting coat removal, delicate nail tipping, ear check, and sanitary trim.', 68.00, 1),
('Holland Lop Herbal Lavender Dry-Spa', 'Silver', '100% waterless calming chamomile & lavender dry foam cleanse, delicate scent-gland check, sanitary trim, and organic paw balm massage for sensitive bunnies.', 75.00, 1),
('Persian & Maine Coon Lion/Teddy Clip', 'Gold', 'Safe pelted-mat removal and stylish teddy or lion cut performed by two certified feline handlers without any sedation.', 135.00, 1),
('Angora & Lionhead Detangling Spa', 'Gold', 'Specialized wool-coat dematting, cooling belly trim to prevent heatstroke, and organic chamomile paw pad conditioning.', 88.00, 1),
('Ultrasonic Emmi-Pet Dental Hygiene', 'Silver', 'Motionless, vibration-free ultrasound tooth cleaning that softens plaque and neutralizes gum bacteria for fresher breath.', 85.00, 1),
('Double-Coat De-Shedding Mud Treatment', 'Gold', 'Ideal for Huskies, Corgis, and Golden Retrievers. Releases up to 85% of trapped dead undercoat using argan oil conditioning.', 130.00, 1),
('Feline Claw Spa & Soft Paws Application', 'Bronze', 'Precision nail trim, paw pad fur neatening, organic shea butter massage, and optional vinyl nail cap fitting.', 55.00, 1),
('Bronze Essential Package', 'Bronze', '2x Botanical Cleansing Wash & Blowout, Nail Clipping & Filing, Hygienic Trim, Mint Breath Freshener.', 75.00, 1),
('Silver Deluxe Package', 'Silver', '3x Deep Coat Conditioning Wash, Nail Clipping & Paw Buffing, Full Breed Scissor Trim, Ultrasonic Plaque Softening.', 125.00, 1),
('Gold Royal Package', 'Gold', 'Ozone Microbubble Hydro-Spa, Medicated Coat Mask, Full Show-Standard Styling, Full Dental + Ear Treatment.', 175.00, 1);
