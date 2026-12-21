-- HEALWELL seed data: verified clinic facts only. No invented prices (services = 0 until admin sets them),
-- except Initial Consultation NPR 600 as confirmed. No admin user here: setup.php creates it with your password.
INSERT INTO clinics (id, name, slug, address, phone, mobile, email, timezone, currency)
VALUES (1, 'HealWell Physiotherapy & Sports Rehabilitation', 'healwell',
        'Malepatan, Pokhara-05, Nepal', '061-552233', '+977-9856082233',
        'healthhealwell@gmail.com', 'Asia/Kathmandu', 'NPR')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO services (clinic_id, name, category, description, price, default_duration_min, sessions_included) VALUES
(1, 'Initial Consultation', 'Consultation', 'Initial physiotherapy assessment and consultation.', 600, 30, 1),
(1, 'Sports Injury Rehabilitation', 'Physiotherapy', 'Rehabilitation for sports injuries. Set the price in Services.', 0, 45, 1),
(1, 'Stroke Rehabilitation', 'Physiotherapy', 'Neurological rehabilitation after stroke. Set the price in Services.', 0, 45, 1),
(1, 'Muscle Rehabilitation', 'Physiotherapy', 'Muscle injury rehabilitation. Set the price in Services.', 0, 45, 1),
(1, 'Posture Correction', 'Physiotherapy', 'Posture assessment and correction therapy. Set the price in Services.', 0, 30, 1);

INSERT INTO settings (clinic_id, setting_key, setting_value) VALUES
(1, 'clinic_name', 'HealWell Physiotherapy & Sports Rehabilitation'),
(1, 'clinic_address', 'Malepatan, Pokhara-05, Nepal'),
(1, 'clinic_phone', '061-552233'),
(1, 'clinic_mobile', '+977-9856082233'),
(1, 'clinic_email', 'healthhealwell@gmail.com'),
(1, 'clinic_website', 'https://healwellhc.com'),
(1, 'clinic_pan', ''),
(1, 'consultation_fee', '600'),
(1, 'currency', 'NPR'),
(1, 'open_time', '08:00'),
(1, 'close_time', '20:00'),
(1, 'closed_days', '6'),
(1, 'default_duration_min', '30'),
(1, 'tax_percent', '0'),
(1, 'invoice_footer', 'Thank you for choosing HealWell. Please bring this invoice on your next visit.'),
(1, 'invoice_prefix', 'HW-INV-'),
(1, 'receipt_prefix', 'HW-RCT-'),
(1, 'patient_prefix', 'HW-P-'),
(1, 'default_discount_percent', '0'),
(1, 'max_discount_percent', '100'),
(1, 'tax_enabled', '1'),
(1, 'tax_label', 'Tax'),
(1, 'default_payment_method', 'cash'),
(1, 'clinic_rooms', 'Room 1, Room 2, Gym Area'),
(1, 'brand_name', 'HEALWELL'),
(1, 'brand_tagline', 'Clinic Management'),
(1, 'brand_primary_color', ''),
(1, 'brand_accent_color', ''),
(1, 'theme_default', 'light'),
(1, 'consent_text', 'I consent to physiotherapy assessment and treatment at HealWell, and to my clinical records being stored securely by the clinic for my care.')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
