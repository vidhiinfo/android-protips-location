// Fills the database with an admin, two employers and sample stenographers across states.
import bcrypt from 'bcryptjs';
import { one, run, pool, migrate } from './db.js';

await migrate();

const hash = bcrypt.hashSync('password123', 10);
const addUser = async (role, name, email, phone, organisation = null) => {
  const existing = await one('SELECT id FROM users WHERE email = ?', [email]);
  if (existing) return existing.id;
  return (await run('INSERT INTO users (role, name, email, phone, phone_verified, password_hash, organisation) VALUES (?,?,?,?,1,?,?)',
    [role, name, email, phone, hash, organisation])).insertId;
};

await addUser('admin', 'Portal Admin', 'admin@stenohire.test', '+919000000000');
await addUser('employer', 'Anil Mehta', 'employer@stenohire.test', '+919811111111', 'Mehta & Associates, Advocates');
await addUser('employer', 'District Court Office', 'court@stenohire.test', '+919822222222', 'District Court, Ludhiana');

const stenos = [
  ['Priya Sharma', 'female', 'Punjab', 'Ludhiana', 'Ludhiana', ['English', 'Hindi'], ['SSC Stenographer Grade C', 'Graduate'], 120, 45, 6, 'full-time', 28000, 1],
  ['Harpreet Kaur', 'female', 'Punjab', 'Amritsar', 'Amritsar', ['Punjabi', 'English'], ['ITI Stenography (English)'], 100, 40, 3, 'part-time', 18000, 1],
  ['Gurpreet Singh', 'male', 'Punjab', 'Ludhiana', 'Khanna', ['Punjabi', 'Hindi'], ['Diploma in Stenography'], 90, 38, 2, 'freelance', 15000, 0],
  ['Rohit Verma', 'male', 'Punjab', 'Mohali', 'Kharar', ['English'], ['Court Stenographer certificate', 'Graduate'], 140, 50, 10, 'full-time', 40000, 1],
  ['Neha Gupta', 'female', 'Delhi', 'South Delhi', 'Saket', ['English', 'Hindi'], ['SSC Stenographer Grade C', 'Post Graduate'], 130, 55, 8, 'full-time', 38000, 1],
  ['Amit Kumar', 'male', 'Delhi', 'East Delhi', 'Laxmi Nagar', ['Hindi'], ['SSC Stenographer Grade D'], 80, 35, 1, 'contract', 16000, 0],
  ['Sunita Yadav', 'female', 'Haryana', 'Gurugram', 'Gurugram', ['Hindi', 'English'], ['ITI Stenography (Hindi)'], 100, 42, 4, 'full-time', 22000, 1],
  ['Vikas Malik', 'male', 'Haryana', 'Panchkula', 'Panchkula', ['English'], ['Diploma in Stenography', 'Graduate'], 110, 48, 5, 'part-time', 20000, 1],
  ['Anjali Deshmukh', 'female', 'Maharashtra', 'Pune', 'Pune', ['Marathi', 'English'], ['Diploma in Stenography'], 110, 44, 7, 'full-time', 30000, 1],
  ['Rahul Patil', 'male', 'Maharashtra', 'Mumbai', 'Andheri', ['English', 'Hindi', 'Marathi'], ['Court Stenographer certificate'], 150, 60, 12, 'full-time', 45000, 1],
  ['Kavita Joshi', 'female', 'Rajasthan', 'Jaipur', 'Jaipur', ['Hindi'], ['ITI Stenography (Hindi)', 'Graduate'], 100, 40, 3, 'freelance', 17000, 0],
  ['Mohammed Arif', 'male', 'Uttar Pradesh', 'Lucknow', 'Lucknow', ['Hindi', 'Urdu'], ['SSC Stenographer Grade D'], 95, 39, 4, 'full-time', 21000, 1],
  ['Lakshmi Iyer', 'female', 'Tamil Nadu', 'Chennai', 'Adyar', ['Tamil', 'English'], ['Diploma in Stenography', 'Graduate'], 120, 52, 9, 'full-time', 35000, 1],
  ['Sourav Das', 'male', 'West Bengal', 'Kolkata', 'Salt Lake', ['Bengali', 'English'], ['SSC Stenographer Grade C'], 115, 46, 5, 'contract', 26000, 0],
  ['Meera Nair', 'female', 'Kerala', 'Ernakulam', 'Kochi', ['Malayalam', 'English'], ['ITI Stenography (English)'], 105, 47, 6, 'part-time', 24000, 1],
  ['Jaspreet Gill', 'male', 'Chandigarh', 'Chandigarh', 'Sector 17', ['English', 'Punjabi'], ['Court Stenographer certificate', 'Post Graduate'], 135, 58, 11, 'full-time', 42000, 1],
];

for (const [i, [name, gender, state, district, city, langs, quals, sh, ty, exp, avail, sal, ver]] of stenos.entries()) {
  const email = name.toLowerCase().replace(/[^a-z]+/g, '.') + '@stenohire.test';
  const id = await addUser('steno', name, email, `+9198${76543210 + i}`);
  const about = `${exp} years of experience in dictation, transcription and office correspondence. Comfortable with ${langs.join(' and ')} shorthand.`;
  await run(`INSERT IGNORE INTO steno_profiles (user_id, gender, state, district, city, languages, qualifications,
    shorthand_wpm, typing_wpm, experience_years, availability, expected_salary, about, verified) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)`,
    [id, gender, state, district, city, JSON.stringify(langs), JSON.stringify(quals), sh, ty, exp, avail, sal, about, ver]);
}
await pool.end();

console.log('Seeded. All sample accounts use the password: password123');
console.log('  admin@stenohire.test   employer@stenohire.test   priya.sharma@stenohire.test');
console.log('  Mobile OTP login: employer 9811111111, Priya Sharma 9876543210 (code appears in the server log with SMS_PROVIDER=console)');
