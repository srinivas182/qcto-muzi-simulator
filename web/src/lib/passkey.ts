/**
 * SEC-1c: passkeys in the browser (WebAuthn), without a library: the server sends base64url options, the browser
 * answers, we send base64url back. A passkey is unlocked by the person's face, fingerprint or screen lock.
 */
const toBytes = (b64url: string): ArrayBuffer => {
  const b64 = b64url.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((b64url.length + 3) % 4);
  const bin = atob(b64);
  const out = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
  return out.buffer;
};
const toB64 = (buf: ArrayBuffer): string => {
  let s = '';
  new Uint8Array(buf).forEach((b) => (s += String.fromCharCode(b)));
  return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

/** Whether this browser can use passkeys at all. */
export const passkeysSupported = (): boolean => typeof window !== 'undefined' && 'PublicKeyCredential' in window && !!navigator.credentials;

type Desc = { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] };
type CreateOptions = { publicKey: Omit<PublicKeyCredentialCreationOptions, 'challenge' | 'user' | 'excludeCredentials'> & { challenge: string; user: { id: string; name: string; displayName: string }; excludeCredentials?: Desc[] } };
type GetOptions = { publicKey: Omit<PublicKeyCredentialRequestOptions, 'challenge' | 'allowCredentials'> & { challenge: string; allowCredentials?: Desc[] } };

const desc = (list?: Desc[]) => list?.map((d) => ({ ...d, id: toBytes(d.id) }));

/** Make a new passkey; returns what the server needs to save it. */
export async function createPasskey(options: CreateOptions): Promise<{ client_data_json: string; attestation_object: string }> {
  const pk = options.publicKey;
  const cred = (await navigator.credentials.create({
    publicKey: { ...pk, challenge: toBytes(pk.challenge), user: { ...pk.user, id: toBytes(pk.user.id) }, excludeCredentials: desc(pk.excludeCredentials) },
  })) as PublicKeyCredential;
  const r = cred.response as AuthenticatorAttestationResponse;
  return { client_data_json: toB64(r.clientDataJSON), attestation_object: toB64(r.attestationObject) };
}

/** Sign in with a passkey; returns what the server needs to check it. */
export async function signInWithPasskey(options: GetOptions): Promise<{ id: string; client_data_json: string; authenticator_data: string; signature: string }> {
  const pk = options.publicKey;
  const cred = (await navigator.credentials.get({ publicKey: { ...pk, challenge: toBytes(pk.challenge), allowCredentials: desc(pk.allowCredentials) } })) as PublicKeyCredential;
  const r = cred.response as AuthenticatorAssertionResponse;
  return { id: toB64(cred.rawId), client_data_json: toB64(r.clientDataJSON), authenticator_data: toB64(r.authenticatorData), signature: toB64(r.signature) };
}
