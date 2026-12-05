
USE equiprent;

DELETE FROM audit_logs;
DELETE FROM notifications;
DELETE FROM reviews;
DELETE FROM maintenance;
DELETE FROM booking_payments;
DELETE FROM `returns`;
DELETE FROM bookings;
DELETE FROM equipment_images;
DELETE FROM equipment;
DELETE FROM categories;
DELETE FROM owner_profiles;
DELETE FROM customer_profiles;
DELETE FROM cities;
DELETE FROM users;

-- Restart ID counters from 1
ALTER TABLE audit_logs AUTO_INCREMENT = 1;
ALTER TABLE notifications AUTO_INCREMENT = 1;
ALTER TABLE reviews AUTO_INCREMENT = 1;
ALTER TABLE maintenance AUTO_INCREMENT = 1;
ALTER TABLE booking_payments AUTO_INCREMENT = 1;
ALTER TABLE `returns` AUTO_INCREMENT = 1;
ALTER TABLE bookings AUTO_INCREMENT = 1;
ALTER TABLE equipment_images AUTO_INCREMENT = 1;
ALTER TABLE equipment AUTO_INCREMENT = 1;
ALTER TABLE categories AUTO_INCREMENT = 1;
ALTER TABLE cities AUTO_INCREMENT = 1;
ALTER TABLE users AUTO_INCREMENT = 1;

-- 1. CITIES
INSERT INTO cities (id, city_name, province) VALUES
  (1, 'Hyderabad', 'Sindh'),
  (2, 'Karachi', 'Sindh'),
  (3, 'Lahore', 'Punjab'),
  (4, 'Islamabad', 'Islamabad Capital Territory'),
  (5, 'Sukkur', 'Sindh'),
  (6, 'Multan', 'Punjab');

-- 2. USERS  (1 admin, 5 owners, 8 customers)
INSERT INTO users (id, name, email, phone, password_hash, role, status) VALUES
  (1, 'Admin EquipRent', 'admin@equiprent.pk', '03001110000', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'admin', 'active'),
  (2, 'Ali Raza', 'ali.owner@equiprent.pk', '03001110001', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'owner', 'active'),
  (3, 'Sara Khan', 'sara.owner@equiprent.pk', '03001110002', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'owner', 'active'),
  (4, 'Hamza Butt', 'hamza.owner@equiprent.pk', '03001110003', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'owner', 'active'),
  (5, 'Imran Memon', 'imran.owner@equiprent.pk', '03001110004', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'owner', 'active'),
  (6, 'Bilal Shaikh', 'bilal.owner@equiprent.pk', '03001110005', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'owner', 'active'),
  (7, 'Zain Ahmed', 'zain@example.com', '03111220001', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (8, 'Ayesha Siddiqui', 'ayesha@example.com', '03111220002', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (9, 'Usman Qureshi', 'usman@example.com', '03111220003', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (10, 'Fatima Noor', 'fatima@example.com', '03111220004', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (11, 'Hassan Javed', 'hassan@example.com', '03111220005', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (12, 'Mehwish Ali', 'mehwish@example.com', '03111220006', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (13, 'Kashif Rajput', 'kashif@example.com', '03111220007', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'active'),
  (14, 'Danish Malik', 'danish@example.com', '03111220008', '$2y$10$ixPqt5rFve9TgEH4ejO5Q.6Isy06po4YiWRw4Z6uRztOlsIfJosXa', 'customer', 'suspended');

-- 3. CUSTOMER PROFILES
INSERT INTO customer_profiles (user_id, cnic, address, city_id) VALUES
  (7, '41303-1234567-1', 'House 12, Latifabad Unit 7', 1),
  (8, '42101-2345678-2', 'Flat 5B, Gulshan-e-Iqbal Block 13', 2),
  (9, '41303-3456789-3', 'Qasimabad Phase 1', 1),
  (10, '35202-4567890-4', 'DHA Phase 5, Street 9', 3),
  (11, '61101-5678901-5', 'G-11/2, Street 34', 4),
  (12, '42201-6789012-6', 'Clifton Block 2', 2),
  (13, '45504-7890123-7', 'Military Road, Sukkur', 5),
  (14, '36302-8901234-8', 'Gulgasht Colony', 6);

-- 4. OWNER PROFILES  (owner 6 is still waiting for admin verification)
INSERT INTO owner_profiles (user_id, business_name, cnic, address, city_id, verification_document, verification_status, rejection_reason, verified_by, verified_at) VALUES
  (2, 'Ali Camera Rentals', '41303-1111111-1', 'Saddar, Hyderabad', 1, 'uploads/documents/owner_2.pdf', 'verified', NULL, 1, '2026-08-01 10:00:00'),
  (3, 'Karachi Sound & Light', '42101-2222222-2', 'Tariq Road, Karachi', 2, 'uploads/documents/owner_3.pdf', 'verified', NULL, 1, '2026-08-03 11:30:00'),
  (4, 'Lahore Tech Hub', '35202-3333333-3', 'Hall Road, Lahore', 3, 'uploads/documents/owner_4.pdf', 'verified', NULL, 1, '2026-08-05 09:15:00'),
  (5, 'Sindh Power & Construction', '41303-4444444-4', 'Site Area, Hyderabad', 1, 'uploads/documents/owner_5.pdf', 'verified', NULL, 1, '2026-08-07 14:45:00'),
  (6, 'Bilal Tools Store', '45504-5555555-5', 'Barrage Road, Sukkur', 5, 'uploads/documents/owner_6.pdf', 'pending', NULL, NULL, NULL);

-- 5. CATEGORIES
INSERT INTO categories (id, name, description) VALUES
  (1, 'Cameras & Photography', 'DSLR, mirrorless cameras, lenses, drones'),
  (2, 'Laptops & Computers', 'Laptops, desktops and workstations'),
  (3, 'Projectors', 'Projectors and screens for events and classes'),
  (4, 'Sound Systems', 'Speakers, mixers and microphones'),
  (5, 'Generators', 'Petrol and diesel generators'),
  (6, 'Construction Machinery', 'Heavy machinery for construction work'),
  (7, 'Tools & Others', 'Power tools and other rentable equipment');

-- 6. EQUIPMENT  (32 listings; only VERIFIED owners 2-5 have listings)
INSERT INTO equipment (id, owner_id, category_id, city_id, title, description, brand, model, daily_price, security_deposit, late_fee_per_day, condition_status) VALUES
  (1, 2, 1, 1, 'Canon EOS 90D DSLR Camera', 'Clean, well-maintained Canon EOS 90D DSLR Camera. Ideal for events, shoots and university projects. Charger and bag included.', 'Canon', 'EOS 90D', 1500.00, 10000.00, 500.00, 'available'),
  (2, 2, 1, 1, 'Sony Alpha A7 III Mirrorless', 'Clean, well-maintained Sony Alpha A7 III Mirrorless. Ideal for events, shoots and university projects. Charger and bag included.', 'Sony', 'A7 III', 2500.00, 20000.00, 800.00, 'rented'),
  (3, 2, 1, 1, 'Nikon D7500 DSLR Camera', 'Clean, well-maintained Nikon D7500 DSLR Camera. Ideal for events, shoots and university projects. Charger and bag included.', 'Nikon', 'D7500', 1300.00, 8000.00, 400.00, 'available'),
  (4, 2, 1, 1, 'Canon 70-200mm f/2.8 Lens', 'Clean, well-maintained Canon 70-200mm f/2.8 Lens. Ideal for events, shoots and university projects. Charger and bag included.', 'Canon', 'EF 70-200mm', 1000.00, 8000.00, 300.00, 'available'),
  (5, 2, 1, 1, 'DJI Mini 3 Pro Drone', 'Clean, well-maintained DJI Mini 3 Pro Drone. Ideal for events, shoots and university projects. Charger and bag included.', 'DJI', 'Mini 3 Pro', 3000.00, 25000.00, 1000.00, 'available'),
  (6, 2, 1, 1, 'GoPro HERO 11 Action Camera', 'Clean, well-maintained GoPro HERO 11 Action Camera. Ideal for events, shoots and university projects. Charger and bag included.', 'GoPro', 'HERO 11', 800.00, 5000.00, 300.00, 'available'),
  (7, 2, 7, 1, 'Godox SL60W Studio Light Kit', 'Godox SL60W Studio Light Kit. Safety guidance provided at pickup.', 'Godox', 'SL60W', 700.00, 4000.00, 200.00, 'available'),
  (8, 2, 3, 1, 'Epson EB-X51 Projector', 'Epson EB-X51 Projector for presentations, classes and events. HDMI cable included.', 'Epson', 'EB-X51', 1200.00, 7000.00, 400.00, 'available'),
  (9, 3, 3, 2, 'BenQ MH560 Full HD Projector', 'BenQ MH560 Full HD Projector for presentations, classes and events. HDMI cable included.', 'BenQ', 'MH560', 1500.00, 8000.00, 500.00, 'available'),
  (10, 3, 3, 2, 'Optoma HD146X Projector', 'Optoma HD146X Projector for presentations, classes and events. HDMI cable included.', 'Optoma', 'HD146X', 1300.00, 7000.00, 400.00, 'available'),
  (11, 3, 3, 2, '120-inch Tripod Projector Screen', '120-inch Tripod Projector Screen for presentations, classes and events. HDMI cable included.', 'Generic', '120in', 400.00, 2000.00, 150.00, 'available'),
  (12, 3, 4, 2, 'JBL PartyBox 310 Speaker', 'JBL PartyBox 310 Speaker for weddings, parties and seminars. Tested before every rental.', 'JBL', 'PartyBox 310', 1800.00, 10000.00, 600.00, 'available'),
  (13, 3, 4, 2, 'Yamaha MG10XU Mixer', 'Yamaha MG10XU Mixer for weddings, parties and seminars. Tested before every rental.', 'Yamaha', 'MG10XU', 1000.00, 6000.00, 300.00, 'available'),
  (14, 3, 4, 2, 'Shure SM58 Microphone Set (4 pcs)', 'Shure SM58 Microphone Set (4 pcs) for weddings, parties and seminars. Tested before every rental.', 'Shure', 'SM58', 900.00, 5000.00, 300.00, 'available'),
  (15, 3, 4, 2, 'Complete DJ Sound System', 'Complete DJ Sound System for weddings, parties and seminars. Tested before every rental.', 'Pioneer', 'DDJ-400 Set', 5000.00, 30000.00, 1500.00, 'available'),
  (16, 3, 4, 2, 'Bose L1 Compact PA System', 'Bose L1 Compact PA System for weddings, parties and seminars. Tested before every rental.', 'Bose', 'L1 Compact', 3500.00, 20000.00, 1000.00, 'available'),
  (17, 4, 2, 3, 'Dell XPS 15 Laptop', 'Dell XPS 15 Laptop in excellent working condition. Charger and carry bag included.', 'Dell', 'XPS 15 9520', 2500.00, 40000.00, 800.00, 'available'),
  (18, 4, 2, 3, 'Apple MacBook Pro 14 M3', 'Apple MacBook Pro 14 M3 in excellent working condition. Charger and carry bag included.', 'Apple', 'MacBook Pro 14', 3500.00, 60000.00, 1200.00, 'available'),
  (19, 4, 2, 3, 'HP EliteBook 840 G8', 'HP EliteBook 840 G8 in excellent working condition. Charger and carry bag included.', 'HP', 'EliteBook 840', 1500.00, 25000.00, 500.00, 'available'),
  (20, 4, 2, 3, 'Lenovo Legion 5 Gaming Laptop', 'Lenovo Legion 5 Gaming Laptop in excellent working condition. Charger and carry bag included.', 'Lenovo', 'Legion 5', 2800.00, 45000.00, 900.00, 'available'),
  (21, 4, 2, 3, 'Gaming PC RTX 4070 Workstation', 'Gaming PC RTX 4070 Workstation in excellent working condition. Charger and carry bag included.', 'Custom', 'RTX 4070 Build', 4000.00, 70000.00, 1300.00, 'available'),
  (22, 4, 2, 3, 'Apple iPad Pro 12.9', 'Apple iPad Pro 12.9 in excellent working condition. Charger and carry bag included.', 'Apple', 'iPad Pro 12.9', 1800.00, 35000.00, 600.00, 'available'),
  (23, 4, 7, 3, 'Dell 27-inch 4K Monitor', 'Dell 27-inch 4K Monitor. Safety guidance provided at pickup.', 'Dell', 'U2723QE', 800.00, 15000.00, 300.00, 'available'),
  (24, 5, 5, 1, 'Honda EU22i Inverter Generator', 'Honda EU22i Inverter Generator. Serviced regularly. Fuel is the customer''s responsibility.', 'Honda', 'EU22i', 3000.00, 20000.00, 1000.00, 'available'),
  (25, 5, 5, 1, 'Jasco 5kVA Petrol Generator', 'Jasco 5kVA Petrol Generator. Serviced regularly. Fuel is the customer''s responsibility.', 'Jasco', 'J-5000', 2500.00, 15000.00, 800.00, 'under_maintenance'),
  (26, 5, 5, 1, 'Perkins 20kVA Diesel Generator', 'Perkins 20kVA Diesel Generator. Serviced regularly. Fuel is the customer''s responsibility.', 'Perkins', '20kVA', 8000.00, 50000.00, 2500.00, 'available'),
  (27, 5, 6, 1, 'JCB 3CX Backhoe Loader', 'JCB 3CX Backhoe Loader with trained-operator option. Suitable for construction sites.', 'JCB', '3CX', 25000.00, 150000.00, 8000.00, 'available'),
  (28, 5, 6, 1, 'Concrete Mixer Machine 1 Bag', 'Concrete Mixer Machine 1 Bag with trained-operator option. Suitable for construction sites.', 'Generic', 'CM-1Bag', 3500.00, 20000.00, 1000.00, 'available'),
  (29, 5, 7, 1, 'Bosch Rotary Hammer Drill', 'Bosch Rotary Hammer Drill. Safety guidance provided at pickup.', 'Bosch', 'GBH 2-26', 600.00, 4000.00, 200.00, 'available'),
  (30, 5, 7, 1, 'Makita Angle Grinder Kit', 'Makita Angle Grinder Kit. Safety guidance provided at pickup.', 'Makita', 'GA9020', 500.00, 3000.00, 150.00, 'available'),
  (31, 5, 6, 1, 'Plate Compactor Machine', 'Plate Compactor Machine with trained-operator option. Suitable for construction sites.', 'Honda', 'GX160', 4000.00, 25000.00, 1200.00, 'unavailable'),
  (32, 5, 7, 1, 'Aluminium Scaffolding Set', 'Aluminium Scaffolding Set. Safety guidance provided at pickup.', 'Generic', '6m Set', 2000.00, 15000.00, 600.00, 'available');

-- 7. EQUIPMENT IMAGES  (one cover photo per listing; image files are added later)
INSERT INTO equipment_images (equipment_id, image_path, is_primary) VALUES
  (1, 'assets/uploads/equipment/eq_01.jpg', 1),
  (2, 'assets/uploads/equipment/eq_02.jpg', 1),
  (3, 'assets/uploads/equipment/eq_03.jpg', 1),
  (4, 'assets/uploads/equipment/eq_04.jpg', 1),
  (5, 'assets/uploads/equipment/eq_05.jpg', 1),
  (6, 'assets/uploads/equipment/eq_06.jpg', 1),
  (7, 'assets/uploads/equipment/eq_07.jpg', 1),
  (8, 'assets/uploads/equipment/eq_08.jpg', 1),
  (9, 'assets/uploads/equipment/eq_09.jpg', 1),
  (10, 'assets/uploads/equipment/eq_10.jpg', 1),
  (11, 'assets/uploads/equipment/eq_11.jpg', 1),
  (12, 'assets/uploads/equipment/eq_12.jpg', 1),
  (13, 'assets/uploads/equipment/eq_13.jpg', 1),
  (14, 'assets/uploads/equipment/eq_14.jpg', 1),
  (15, 'assets/uploads/equipment/eq_15.jpg', 1),
  (16, 'assets/uploads/equipment/eq_16.jpg', 1),
  (17, 'assets/uploads/equipment/eq_17.jpg', 1),
  (18, 'assets/uploads/equipment/eq_18.jpg', 1),
  (19, 'assets/uploads/equipment/eq_19.jpg', 1),
  (20, 'assets/uploads/equipment/eq_20.jpg', 1),
  (21, 'assets/uploads/equipment/eq_21.jpg', 1),
  (22, 'assets/uploads/equipment/eq_22.jpg', 1),
  (23, 'assets/uploads/equipment/eq_23.jpg', 1),
  (24, 'assets/uploads/equipment/eq_24.jpg', 1),
  (25, 'assets/uploads/equipment/eq_25.jpg', 1),
  (26, 'assets/uploads/equipment/eq_26.jpg', 1),
  (27, 'assets/uploads/equipment/eq_27.jpg', 1),
  (28, 'assets/uploads/equipment/eq_28.jpg', 1),
  (29, 'assets/uploads/equipment/eq_29.jpg', 1),
  (30, 'assets/uploads/equipment/eq_30.jpg', 1),
  (31, 'assets/uploads/equipment/eq_31.jpg', 1),
  (32, 'assets/uploads/equipment/eq_32.jpg', 1);

-- 8. BOOKINGS  (all 7 statuses; booking 8 is a PENDING request that overlaps confirmed booking 7)
INSERT INTO bookings (id, customer_id, equipment_id, start_date, end_date, total_days, daily_price, rental_cost, security_deposit, late_fee_per_day, total_amount, status, customer_note, rejection_reason, cancellation_reason, confirmed_at, picked_up_at, completed_at, cancelled_at, created_at) VALUES
  (1, 7, 1, '2026-10-05', '2026-10-07', 3, 1500.00, 4500.00, 10000.00, 500.00, 14500.00, 'completed', 'For a university event shoot', NULL, NULL, '2026-09-28 15:00:00', '2026-10-05 09:00:00', '2026-10-07 18:00:00', NULL, '2026-09-28 10:00:00'),
  (2, 8, 9, '2026-10-12', '2026-10-13', 2, 1500.00, 3000.00, 8000.00, 500.00, 11000.00, 'completed', 'Office presentation', NULL, NULL, '2026-10-05 16:00:00', '2026-10-12 09:30:00', '2026-10-15 17:00:00', NULL, '2026-10-05 12:00:00'),
  (3, 9, 5, '2026-10-20', '2026-10-22', 3, 3000.00, 9000.00, 25000.00, 1000.00, 34000.00, 'completed', 'Aerial shots for a wedding', NULL, NULL, '2026-10-14 13:00:00', '2026-10-20 08:00:00', '2026-10-23 19:00:00', NULL, '2026-10-14 09:00:00'),
  (4, 10, 25, '2026-11-01', '2026-11-05', 5, 2500.00, 12500.00, 15000.00, 800.00, 27500.00, 'completed', 'Backup power for a function', NULL, NULL, '2026-10-25 14:00:00', '2026-11-01 10:00:00', '2026-11-05 20:00:00', NULL, '2026-10-25 11:00:00'),
  (5, 7, 2, '2026-11-25', '2026-11-29', 5, 2500.00, 12500.00, 20000.00, 800.00, 32500.00, 'active', 'Short film project', NULL, NULL, '2026-11-18 18:00:00', '2026-11-25 09:00:00', NULL, NULL, '2026-11-18 10:00:00'),
  (6, 11, 17, '2026-12-05', '2026-12-07', 3, 2500.00, 7500.00, 40000.00, 800.00, 47500.00, 'confirmed', 'Software demo', NULL, NULL, '2026-11-21 10:00:00', NULL, NULL, NULL, '2026-11-20 14:00:00'),
  (7, 8, 1, '2026-12-10', '2026-12-12', 3, 1500.00, 4500.00, 10000.00, 500.00, 14500.00, 'confirmed', 'Family wedding', NULL, NULL, '2026-11-22 17:00:00', NULL, NULL, NULL, '2026-11-22 09:00:00'),
  (8, 9, 1, '2026-12-11', '2026-12-13', 3, 1500.00, 4500.00, 10000.00, 500.00, 14500.00, 'pending', 'Product photography', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-24 20:00:00'),
  (9, 12, 13, '2026-12-15', '2026-12-16', 2, 1000.00, 2000.00, 6000.00, 300.00, 8000.00, 'pending', 'College music night', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-26 11:00:00'),
  (10, 10, 9, '2026-11-20', '2026-11-21', 2, 1500.00, 3000.00, 8000.00, 500.00, 11000.00, 'rejected', NULL, 'Projector reserved for servicing on these dates', NULL, NULL, NULL, NULL, NULL, '2026-11-10 10:00:00'),
  (11, 11, 21, '2026-12-01', '2026-12-03', 3, 4000.00, 12000.00, 70000.00, 1300.00, 82000.00, 'cancelled', 'Gaming tournament', NULL, 'Event postponed', '2026-11-15 19:00:00', NULL, NULL, '2026-11-19 12:00:00', '2026-11-15 13:00:00'),
  (12, 13, 29, '2026-11-10', '2026-11-11', 2, 600.00, 1200.00, 4000.00, 200.00, 5200.00, 'expired', 'Home renovation', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 09:00:00'),
  (13, 12, 18, '2026-09-15', '2026-09-20', 6, 3500.00, 21000.00, 60000.00, 1200.00, 81000.00, 'completed', 'Video editing work', NULL, NULL, '2026-09-08 15:00:00', '2026-09-15 10:00:00', '2026-09-20 18:00:00', NULL, '2026-09-08 10:00:00'),
  (14, 7, 12, '2026-11-08', '2026-11-09', 2, 1800.00, 3600.00, 10000.00, 600.00, 13600.00, 'completed', 'Birthday party', NULL, NULL, '2026-11-02 12:00:00', '2026-11-08 10:00:00', '2026-11-09 21:00:00', NULL, '2026-11-02 10:00:00'),
  (15, 13, 24, '2026-12-20', '2026-12-22', 3, 3000.00, 9000.00, 20000.00, 1000.00, 29000.00, 'pending', 'Wedding backup power', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-27 09:00:00');

-- 9. RETURNS  (late_fee, refund and extra_due follow the Rule 7 formulas)
INSERT INTO `returns` (booking_id, expected_return_date, actual_return_date, late_days, late_fee, return_condition, damage_charge, damage_notes, refund_amount, extra_due, refund_status, recorded_by) VALUES
  (1, '2026-10-07', '2026-10-07', 0, 0.00, 'good', 0.00, NULL, 10000.00, 0.00, 'refunded', 2),
  (2, '2026-10-13', '2026-10-15', 2, 1000.00, 'good', 0.00, NULL, 7000.00, 0.00, 'refunded', 3),
  (3, '2026-10-22', '2026-10-23', 1, 1000.00, 'minor_damage', 4000.00, 'Propeller guard cracked', 20000.00, 0.00, 'refunded', 2),
  (4, '2026-11-05', '2026-11-05', 0, 0.00, 'major_damage', 22000.00, 'Engine damaged due to overload; alternator burnt', 0.00, 7000.00, 'not_applicable', 5),
  (13, '2026-09-20', '2026-09-20', 0, 0.00, 'good', 0.00, NULL, 60000.00, 0.00, 'refunded', 4),
  (14, '2026-11-09', '2026-11-09', 0, 0.00, 'good', 0.00, NULL, 10000.00, 0.00, 'refunded', 3);

-- 10. BOOKING PAYMENTS  (simulated; rental and deposit recorded separately)
INSERT INTO booking_payments (booking_id, payment_type, amount, payment_method, status, transaction_ref, recorded_by, paid_at) VALUES
  (1, 'rental', 4500.00, 'cash', 'completed', NULL, 2, '2026-09-28 15:00:00'),
  (1, 'deposit', 10000.00, 'cash', 'completed', NULL, 2, '2026-09-28 15:00:00'),
  (1, 'refund', 10000.00, 'jazzcash', 'completed', 'TXN1002', 2, '2026-10-07 18:00:00'),
  (2, 'rental', 3000.00, 'jazzcash', 'completed', 'TXN1003', 3, '2026-10-05 16:00:00'),
  (2, 'deposit', 8000.00, 'jazzcash', 'completed', 'TXN1004', 3, '2026-10-05 16:00:00'),
  (2, 'late_fee', 1000.00, 'jazzcash', 'completed', 'TXN1005', 3, '2026-10-15 18:00:00'),
  (2, 'refund', 7000.00, 'easypaisa', 'completed', 'TXN1006', 3, '2026-10-15 18:00:00'),
  (3, 'rental', 9000.00, 'easypaisa', 'completed', 'TXN1007', 2, '2026-10-14 13:00:00'),
  (3, 'deposit', 25000.00, 'easypaisa', 'completed', 'TXN1008', 2, '2026-10-14 13:00:00'),
  (3, 'late_fee', 1000.00, 'easypaisa', 'completed', 'TXN1009', 2, '2026-10-23 18:00:00'),
  (3, 'damage', 4000.00, 'easypaisa', 'completed', 'TXN1010', 2, '2026-10-23 18:00:00'),
  (3, 'refund', 20000.00, 'bank_transfer', 'completed', 'TXN1011', 2, '2026-10-23 18:00:00'),
  (4, 'rental', 12500.00, 'bank_transfer', 'completed', 'TXN1012', 5, '2026-10-25 14:00:00'),
  (4, 'deposit', 15000.00, 'bank_transfer', 'completed', 'TXN1013', 5, '2026-10-25 14:00:00'),
  (4, 'damage', 22000.00, 'bank_transfer', 'completed', 'TXN1014', 5, '2026-11-05 18:00:00'),
  (5, 'rental', 12500.00, 'cash', 'completed', NULL, 2, '2026-11-18 18:00:00'),
  (5, 'deposit', 20000.00, 'cash', 'completed', NULL, 2, '2026-11-18 18:00:00'),
  (6, 'rental', 7500.00, 'jazzcash', 'completed', 'TXN1017', 4, '2026-11-21 10:00:00'),
  (6, 'deposit', 40000.00, 'jazzcash', 'completed', 'TXN1018', 4, '2026-11-21 10:00:00'),
  (7, 'rental', 4500.00, 'easypaisa', 'pending', 'TXN1019', 2, NULL),
  (7, 'deposit', 10000.00, 'easypaisa', 'pending', 'TXN1020', 2, NULL),
  (13, 'rental', 21000.00, 'cash', 'completed', NULL, 4, '2026-09-08 15:00:00'),
  (13, 'deposit', 60000.00, 'cash', 'completed', NULL, 4, '2026-09-08 15:00:00'),
  (13, 'refund', 60000.00, 'jazzcash', 'completed', 'TXN1023', 4, '2026-09-20 18:00:00'),
  (14, 'rental', 3600.00, 'jazzcash', 'completed', 'TXN1024', 3, '2026-11-02 12:00:00'),
  (14, 'deposit', 10000.00, 'jazzcash', 'completed', 'TXN1025', 3, '2026-11-02 12:00:00'),
  (14, 'refund', 10000.00, 'easypaisa', 'completed', 'TXN1026', 3, '2026-11-09 18:00:00');

-- 11. MAINTENANCE
INSERT INTO maintenance (equipment_id, related_booking_id, reported_by, issue_description, maintenance_cost, status, start_date, end_date) VALUES
  (25, 4, 5, 'Engine overload damage found at return. Alternator replacement needed.', 18000.00, 'in_progress', '2026-11-06', NULL),
  (5, 3, 2, 'Replaced cracked propeller guard after return.', 3500.00, 'completed', '2026-10-24', '2026-10-26'),
  (30, NULL, 5, 'Routine servicing: carbon brushes and safety guard check.', 1200.00, 'scheduled', '2026-12-01', NULL),
  (31, NULL, 5, 'Engine starter fault, waiting for spare parts.', 6000.00, 'in_progress', '2026-11-15', NULL);

-- 12. REVIEWS  (only for COMPLETED bookings; booking 4 has no review)
INSERT INTO reviews (booking_id, rating, comment) VALUES
  (1, 5, 'Camera was in perfect condition. Smooth pickup and return.'),
  (2, 4, 'Good projector, bright picture. Returned late, my mistake.'),
  (3, 3, 'Drone worked fine but battery life was shorter than expected.'),
  (13, 5, 'MacBook was like new. Highly recommended owner.'),
  (14, 5, 'Loud and clear speaker, party was a hit!');

-- 13. NOTIFICATIONS
INSERT INTO notifications (user_id, type, title, message, link, is_read) VALUES
  (7, 'booking', 'Booking confirmed', 'Your booking #5 for Sony Alpha A7 III is confirmed.', 'customer/bookings.php?id=5', 1),
  (8, 'booking', 'Booking confirmed', 'Your booking #7 for Canon EOS 90D is confirmed.', 'customer/bookings.php?id=7', 0),
  (2, 'booking', 'New booking request', 'New request #8 for Canon EOS 90D (11-13 Dec).', 'owner/bookings.php?id=8', 0),
  (3, 'booking', 'New booking request', 'New request #9 for Yamaha MG10XU Mixer.', 'owner/bookings.php?id=9', 0),
  (10, 'booking', 'Booking rejected', 'Your booking #10 was rejected by the owner.', 'customer/bookings.php?id=10', 1),
  (10, 'return', 'Return recorded', 'Extra Rs. 7,000 due for damage on booking #4.', 'customer/bookings.php?id=4', 0),
  (9, 'return', 'Deposit refunded', 'Rs. 20,000 of your deposit was refunded for booking #3.', 'customer/bookings.php?id=3', 1),
  (13, 'booking', 'Booking expired', 'Your request #12 expired because the owner did not respond.', 'customer/bookings.php?id=12', 0),
  (1, 'verification', 'Owner verification pending', 'Bilal Shaikh submitted documents for verification.', 'admin/owners.php', 0),
  (5, 'booking', 'New booking request', 'New request #15 for Honda EU22i Generator.', 'owner/bookings.php?id=15', 0);

-- 14. AUDIT LOGS
INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address, created_at) VALUES
  (1, 'verify_owner', 'owner_profiles', 2, 'pending', 'verified', '127.0.0.1', '2026-08-01 10:00:00'),
  (1, 'verify_owner', 'owner_profiles', 5, 'pending', 'verified', '127.0.0.1', '2026-08-07 14:45:00'),
  (2, 'confirm_booking', 'bookings', 5, 'pending', 'confirmed', '127.0.0.1', '2026-11-18 18:00:00'),
  (3, 'reject_booking', 'bookings', 10, 'pending', 'rejected', '127.0.0.1', '2026-11-12 10:00:00'),
  (11, 'cancel_booking', 'bookings', 11, 'confirmed', 'cancelled', '127.0.0.1', '2026-11-19 12:00:00'),
  (5, 'record_return', 'returns', 4, NULL, 'major_damage', '127.0.0.1', '2026-11-05 20:00:00'),
  (5, 'update_equipment_status', 'equipment', 25, 'available', 'under_maintenance', '127.0.0.1', '2026-11-06 09:00:00'),
  (1, 'suspend_user', 'users', 14, 'active', 'suspended', '127.0.0.1', '2026-11-20 16:00:00'),
  (NULL, 'expire_booking', 'bookings', 12, 'pending', 'expired', NULL, '2026-11-10 00:00:00');
