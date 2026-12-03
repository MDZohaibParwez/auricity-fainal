/** Same rule as the server: at least 8 characters with a letter and a number. */
export function passwordProblem(pw: string): string | null {
  if (!pw || pw.length < 8) return 'Password kam se kam 8 characters ka hona chahiye.';
  if (!/[A-Za-z]/.test(pw) || !/[0-9]/.test(pw)) return 'Password mein kam se kam ek letter aur ek number hona chahiye.';
  if (/^(password|12345678|qwerty)/i.test(pw)) return 'Ye password bahut common hai, koi aur chuniye.';
  return null;
}
export const PASSWORD_HINT = 'Min 8 characters, letter + number';
