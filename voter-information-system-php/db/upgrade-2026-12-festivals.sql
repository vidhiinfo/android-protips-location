-- =====================================================================
-- Festivals for house-wise greeting cards (Masters > Festivals, Reports > Festival greetings), with the starting list.
-- The application also adds this automatically on the first page load after the update. Safe to run more than once
-- (the list is added only when the table is empty).
-- =====================================================================
CREATE TABLE IF NOT EXISTS festivals (
    id          BIGINT        NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)  NOT NULL,
    name_local  VARCHAR(100),
    fest_date   DATE,
    greeting    VARCHAR(2000),
    color       VARCHAR(7),
    active      TINYINT(1)    NOT NULL DEFAULT 1,
    created_at  DATETIME,
    INDEX idx_festival_date (fest_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO festivals (name, name_local, fest_date, greeting, color, active, created_at)
SELECT * FROM (
SELECT 'x' AS name, 'x' AS name_local, DATE('2000-01-01') AS fest_date, 'x' AS greeting, '#000000' AS color, 1 AS active, NOW() AS created_at FROM DUAL WHERE 1 = 0
UNION ALL SELECT 'Christmas', 'क्रिसमस', '2026-12-25', 'क्रिसमस के इस पावन पर्व पर आपको और आपके परिवार को हार्दिक शुभकामनाएँ। प्रभु यीशु का आशीर्वाद आपके जीवन में प्रेम, शांति और खुशियाँ लाए।', '#B22222', 1, NOW()
UNION ALL SELECT 'New Year', 'नव वर्ष', '2027-01-01', 'नव वर्ष आपके और आपके परिवार के लिए सुख, समृद्धि, उत्तम स्वास्थ्य और नई सफलताएँ लेकर आए। नए साल की हार्दिक शुभकामनाएँ।', '#1E3A8A', 1, NOW()
UNION ALL SELECT 'Lohri', 'लोहड़ी', '2027-01-13', 'लोहड़ी की पावन अग्नि आपके जीवन से सभी दुखों को दूर करे और घर में खुशियों की फसल लहलहाए। लोहड़ी की लख-लख बधाइयाँ।', '#D97706', 1, NOW()
UNION ALL SELECT 'Makar Sankranti', 'मकर संक्रांति', '2027-01-14', 'मकर संक्रांति के पावन अवसर पर सूर्यदेव आपके जीवन को नई ऊर्जा, उमंग और समृद्धि से भर दें। हार्दिक शुभकामनाएँ।', '#EA580C', 1, NOW()
UNION ALL SELECT 'Maha Shivratri', 'महाशिवरात्रि', '2027-03-06', 'महाशिवरात्रि के पावन पर्व पर भगवान भोलेनाथ आपको और आपके परिवार को सुख, शांति और आरोग्य प्रदान करें। हर हर महादेव।', '#4338CA', 1, NOW()
UNION ALL SELECT 'Eid-ul-Fitr', 'ईद-उल-फ़ित्र', '2027-03-10', 'ईद-उल-फ़ित्र के मुबारक मौके पर आपको और आपके परिवार को दिली मुबारकबाद। यह ईद आपके घर में खुशियाँ, अमन और बरकत लाए। ईद मुबारक।', '#047857', 1, NOW()
UNION ALL SELECT 'Holi', 'होली', '2027-03-22', 'रंगों का यह पावन पर्व आपके जीवन में खुशियों, प्रेम और भाईचारे के रंग भर दे। आपको और आपके परिवार को होली की हार्दिक शुभकामनाएँ।', '#DB2777', 1, NOW()
UNION ALL SELECT 'Chaitra Navratri', 'चैत्र नवरात्रि', '2027-04-07', 'चैत्र नवरात्रि और भारतीय नव वर्ष के पावन अवसर पर माँ दुर्गा आपके परिवार पर सदा कृपा बनाए रखें। हार्दिक शुभकामनाएँ।', '#C2410C', 1, NOW()
UNION ALL SELECT 'Baisakhi', 'बैसाखी', '2027-04-14', 'बैसाखी का यह पर्व आपके जीवन में नई फसल की तरह खुशहाली और समृद्धि लाए। बैसाखी की लख-लख बधाइयाँ।', '#CA8A04', 1, NOW()
UNION ALL SELECT 'Ram Navami', 'राम नवमी', '2027-04-15', 'राम नवमी के पावन अवसर पर प्रभु श्रीराम आपके परिवार को सुख, शांति और मर्यादा का आशीर्वाद दें। जय श्रीराम।', '#EA580C', 1, NOW()
UNION ALL SELECT 'Eid-ul-Adha', 'ईद-उल-अज़हा', '2027-05-17', 'ईद-उल-अज़हा के मुबारक मौके पर आपको और आपके परिवार को दिली मुबारकबाद। अल्लाह आपकी हर दुआ कबूल करे। ईद मुबारक।', '#047857', 1, NOW()
UNION ALL SELECT 'Raksha Bandhan', 'रक्षाबंधन', '2027-08-17', 'भाई-बहन के अटूट प्रेम के पर्व रक्षाबंधन पर आपको और आपके परिवार को हार्दिक शुभकामनाएँ।', '#BE185D', 1, NOW()
UNION ALL SELECT 'Janmashtami', 'जन्माष्टमी', '2027-08-25', 'श्रीकृष्ण जन्माष्टमी के पावन अवसर पर नंदलाल आपके घर को खुशियों और प्रेम से भर दें। जय श्रीकृष्ण।', '#1D4ED8', 1, NOW()
UNION ALL SELECT 'Ganesh Chaturthi', 'गणेश चतुर्थी', '2027-09-04', 'गणेश चतुर्थी के शुभ अवसर पर विघ्नहर्ता श्री गणेश आपके जीवन के सभी विघ्न दूर करें। गणपति बप्पा मोरया।', '#D97706', 1, NOW()
UNION ALL SELECT 'Navratri', 'नवरात्रि', '2027-09-30', 'शारदीय नवरात्रि के पावन पर्व पर माँ दुर्गा आपको और आपके परिवार को शक्ति, सुख और समृद्धि प्रदान करें। जय माता दी।', '#B91C1C', 1, NOW()
UNION ALL SELECT 'Dussehra', 'दशहरा', '2027-10-09', 'असत्य पर सत्य की विजय के पर्व विजयादशमी पर आपको और आपके परिवार को हार्दिक शुभकामनाएँ।', '#C2410C', 1, NOW()
UNION ALL SELECT 'Karva Chauth', 'करवा चौथ', '2027-10-18', 'करवा चौथ के पावन पर्व पर आपके परिवार में प्रेम और सौभाग्य सदा बना रहे। हार्दिक शुभकामनाएँ।', '#B91C1C', 1, NOW()
UNION ALL SELECT 'Diwali', 'दीपावली', '2027-10-29', 'दीपों का यह पावन पर्व आपके जीवन को सुख, समृद्धि और खुशियों के प्रकाश से भर दे। माँ लक्ष्मी की कृपा आपके परिवार पर सदा बनी रहे।', '#C2410C', 1, NOW()
UNION ALL SELECT 'Bhai Dooj', 'भाई दूज', '2027-10-31', 'भाई दूज के पावन पर्व पर भाई-बहन का प्रेम सदा अटूट रहे। आपको और आपके परिवार को हार्दिक शुभकामनाएँ।', '#BE185D', 1, NOW()
UNION ALL SELECT 'Chhath Puja', 'छठ पूजा', '2027-11-04', 'छठ महापर्व के पावन अवसर पर छठी मैया और सूर्यदेव आपके परिवार को सुख, समृद्धि और आरोग्य प्रदान करें।', '#B45309', 1, NOW()
UNION ALL SELECT 'Guru Nanak Jayanti', 'गुरु नानक जयंती', '2027-11-14', 'गुरु नानक देव जी के प्रकाश पर्व पर आपको और आपके परिवार को लख-लख बधाइयाँ। वाहेगुरु जी आप पर सदा कृपा बनाए रखें।', '#1E40AF', 1, NOW()
) f
WHERE NOT EXISTS (SELECT 1 FROM festivals);
