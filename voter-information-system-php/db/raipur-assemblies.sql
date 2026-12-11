-- =====================================================================
-- Raipur Lok Sabha (PC 8), Chhattisgarh: its 9 assembly constituencies (Delimitation 2008),
-- English + Hindi names, plus the main Chhattisgarh parties and the two last elections.
-- They fill Masters > Assemblies, Parties, Elections and the Assembly drop-down on the login page.
--
-- RUN: phpMyAdmin > the Raipur database (e.g. electwua_rpvis) > Import > Go
-- Safe to run more than once (existing numbers are updated, not duplicated).
-- =====================================================================
SET NAMES utf8mb4;

-- 1. Only the Raipur segments in the drop-down (assemblies that already have voters are never removed)
DELETE FROM assemblies
 WHERE assembly_no NOT IN (45,46,47,48,49,50,51,52,53)
   AND assembly_no NOT IN (SELECT DISTINCT assembly_no FROM voters);

-- 2. The 9 segments of Raipur Lok Sabha
INSERT INTO assemblies (assembly_no, name, name_local, district, state, reserved_for) VALUES
(45, 'Baloda Bazar', 'बलौदाबाजार', 'Baloda Bazar-Bhatapara', 'Chhattisgarh', 'GEN'),
(46, 'Bhatapara', 'भाटापारा', 'Baloda Bazar-Bhatapara', 'Chhattisgarh', 'GEN'),
(47, 'Dharsiwa', 'धरसींवा', 'Raipur', 'Chhattisgarh', 'GEN'),
(48, 'Raipur Gramin', 'रायपुर ग्रामीण', 'Raipur', 'Chhattisgarh', 'GEN'),
(49, 'Raipur Nagar Paschim', 'रायपुर नगर पश्चिम', 'Raipur', 'Chhattisgarh', 'GEN'),
(50, 'Raipur Nagar Uttar', 'रायपुर नगर उत्तर', 'Raipur', 'Chhattisgarh', 'GEN'),
(51, 'Raipur Nagar Dakshin', 'रायपुर नगर दक्षिण', 'Raipur', 'Chhattisgarh', 'GEN'),
(52, 'Arang', 'आरंग', 'Raipur', 'Chhattisgarh', 'SC'),
(53, 'Abhanpur', 'अभनपुर', 'Raipur', 'Chhattisgarh', 'GEN')
ON DUPLICATE KEY UPDATE name = VALUES(name), name_local = VALUES(name_local), district = VALUES(district),
  state = VALUES(state), reserved_for = VALUES(reserved_for);

-- 3. Main parties in Chhattisgarh (kept as they are when already present; more in Masters > Parties)
INSERT IGNORE INTO parties (short_name, name, name_local, color) VALUES
('BJP', 'Bharatiya Janata Party', 'भारतीय जनता पार्टी', '#FF9933'),
('INC', 'Indian National Congress', 'भारतीय राष्ट्रीय कांग्रेस', '#19AAED'),
('BSP', 'Bahujan Samaj Party', 'बहुजन समाज पार्टी', '#22409A'),
('AAP', 'Aam Aadmi Party', 'आम आदमी पार्टी', '#0066A4'),
('JCCJ', 'Janta Congress Chhattisgarh (J)', 'जनता कांग्रेस छत्तीसगढ़ (जे)', '#E4007C'),
('GGP', 'Gondvana Gantantra Party', 'गोंडवाना गणतंत्र पार्टी', '#F2C200'),
('CPI', 'Communist Party of India', 'भारतीय कम्युनिस्ट पार्टी', '#CC0000'),
('NOTA', 'None of the Above', 'इनमें से कोई नहीं', '#808080');

-- 4. Elections for Form 20 results (Results > Election results, Votes-to-win planner)
INSERT INTO elections (name, type, election_year, current)
SELECT 'Chhattisgarh Assembly 2023', 'ASSEMBLY', 2023, 0 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM elections WHERE name = 'Chhattisgarh Assembly 2023');
INSERT INTO elections (name, type, election_year, current)
SELECT 'Lok Sabha 2024', 'LOK_SABHA', 2024, 0 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM elections WHERE name = 'Lok Sabha 2024');
