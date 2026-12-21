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

INSERT IGNORE INTO settings (clinic_id, setting_key, setting_value) VALUES
(1, 'cancellation_policy', 'Please cancel or reschedule at least 4 hours before your appointment.'),
(1, 'late_policy', 'Arriving more than 15 minutes late may shorten or reschedule your session.'),
(1, 'refund_policy', 'Unused package sessions may be refunded with admin approval. Refunds are recorded on the invoice.'),
(1, 'portal_enabled', '0'),
(1, 'portal_welcome_note', 'Welcome to HealWell. Your appointments, balance and home exercises will appear here.');

INSERT IGNORE INTO clinic_departments (clinic_id, name, description) VALUES
(1, 'Physiotherapy', 'General physiotherapy assessment and treatment'),
(1, 'Sports Rehabilitation', 'Sports injury rehabilitation and return-to-sport');
INSERT IGNORE INTO clinic_rooms (clinic_id, name, capacity) VALUES
(1, 'Room 1', 1),
(1, 'Room 2', 1),
(1, 'Gym Area', 6);
INSERT IGNORE INTO assessment_templates (clinic_id, name, body_region, template_fields, instructions) VALUES
(1, 'Lumbar spine assessment', 'Lower back', 'SLR right (degrees)\nSLR left (degrees)\nSlump test\nLumbar flexion (degrees)\nLumbar extension (degrees)', 'Record each field as Field: value in the assessment.'),
(1, 'Knee assessment', 'Knee', 'Knee flexion ROM (degrees)\nKnee extension lag\nEffusion grade\nLachman / drawer test\nSingle-leg balance (seconds)', 'Compare with the other side.'),
(1, 'Shoulder assessment', 'Shoulder', 'Flexion ROM (degrees)\nAbduction ROM (degrees)\nExternal rotation ROM (degrees)\nPainful arc\nRotator cuff strength (0-5)', 'Note pain location during each movement.');
INSERT IGNORE INTO exercise_library (clinic_id, name, body_region, category, instructions, default_sets, default_reps, default_duration_min, intensity, equipment, precautions) VALUES
(1, 'McKenzie press-up', 'Lower back', 'Mobility', 'Prone press-up keeping hips on the floor, as advised by your physiotherapist.', 3, 10, 5, 'low', 'Treatment bed / mat', 'Stop if leg pain increases; clinician to confirm suitability.'),
(1, 'Glute bridge', 'Hip / Pelvis', 'Strengthening', 'Lift hips until shoulders, hips and knees form a straight line; lower slowly.', 3, 12, 5, 'moderate', 'Mat', 'Keep ribs down; stop if sharp pain.'),
(1, 'Quadriceps sets', 'Knee', 'Strengthening', 'Tighten thigh muscle and press knee gently into the bed; hold 5 seconds.', 3, 10, 5, 'low', 'None', 'Suitable early-stage only if clinician advises.'),
(1, 'Heel slides', 'Knee', 'Mobility', 'Slide heel toward you to bend the knee within comfort, then straighten.', 3, 10, 5, 'low', 'Mat / towel', 'Do not force through sharp pain.'),
(1, 'Pendulum swing', 'Shoulder', 'Mobility', 'Lean forward, let arm hang relaxed and swing in small circles.', 2, 10, 3, 'low', 'None', 'Keep shoulder relaxed; small range first.'),
(1, 'Chin tucks', 'Neck', 'Posture', 'Draw chin straight back as if making a double chin; hold 5 seconds.', 3, 10, 3, 'low', 'None', 'Stop if dizziness or arm symptoms increase.');
