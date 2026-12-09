//! Bounded stdin/stdout adapter for a protected native CloudOS consumer.
//! This binary verifies; it is NOT a signer, enrollment authority, or
//! production admission gate. The caller must supply independently pinned
//! public key and trusted persisted device state, never context from the token.
use base64::{Engine as _, engine::general_purpose::URL_SAFE_NO_PAD};
use kmj_license_core::kslp::{PaidOfflineContext, verify_paid_offline};
use serde::Deserialize;
use serde_json::{Value, json};
use std::io::{self, Read, Write};
use std::process::ExitCode;
use std::time::{SystemTime, UNIX_EPOCH};

const MAX_FRAME_BYTES: usize = 32_768;

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
struct Request {
    token: String,
    pinned_public_key_b64url: String,
    expected_kid: String,
    expected_server: String,
    expected_organization_id: String,
    expected_license_id: String,
    expected_activation_id: String,
    last_trusted_unix_time: i64,
    minimum_sequence: u64,
    known_revoked: bool,
}

fn unix_now() -> Result<i64, &'static str> {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .ok()
        .and_then(|duration| i64::try_from(duration.as_secs()).ok())
        .ok_or("KSLP_CLOCK_UNAVAILABLE")
}

fn valid_identity(value: &str) -> bool {
    !value.is_empty()
        && value.len() <= 256
        && value.trim() == value
        && !value.chars().any(char::is_control)
}

fn verify_frame(frame: &[u8], now: i64) -> Result<Value, &'static str> {
    if frame.len() > MAX_FRAME_BYTES {
        return Err("KSLP_MALFORMED");
    }
    let req: Request = serde_json::from_slice(frame).map_err(|_| "KSLP_MALFORMED")?;
    if [
        &req.expected_kid,
        &req.expected_server,
        &req.expected_organization_id,
        &req.expected_license_id,
        &req.expected_activation_id,
    ]
    .iter()
    .any(|identity| !valid_identity(identity))
    {
        return Err("KSLP_MALFORMED");
    }
    let public_key = URL_SAFE_NO_PAD
        .decode(&req.pinned_public_key_b64url)
        .map_err(|_| "KSLP_UNKNOWN_KID")?;
    if public_key.len() != 32 || URL_SAFE_NO_PAD.encode(&public_key) != req.pinned_public_key_b64url
    {
        return Err("KSLP_UNKNOWN_KID");
    }
    let context = PaidOfflineContext {
        expected_kid: &req.expected_kid,
        expected_server: &req.expected_server,
        expected_organization_id: &req.expected_organization_id,
        expected_license_id: &req.expected_license_id,
        expected_activation_id: &req.expected_activation_id,
        now,
        last_trusted_unix_time: req.last_trusted_unix_time,
        minimum_sequence: req.minimum_sequence,
        known_revoked: req.known_revoked,
    };
    let claims = verify_paid_offline(&req.token, &public_key, &context)?;

    // Only verified runtime policy leaves this process. The token, key,
    // tenant, device, license and activation identifiers are never echoed.
    Ok(json!({
        "valid": true,
        "plan": claims.plan,
        "features": claims.features,
        "limits": claims.limits,
        "expires_at": claims.exp,
        "sequence": claims.sequence,
        "observed_at": now
    }))
}

fn run() -> Result<Value, &'static str> {
    if std::env::args_os().len() != 1 {
        return Err("KSLP_MALFORMED");
    }
    let mut frame = Vec::new();
    io::stdin()
        .take((MAX_FRAME_BYTES + 1) as u64)
        .read_to_end(&mut frame)
        .map_err(|_| "KSLP_MALFORMED")?;
    verify_frame(&frame, unix_now()?)
}

fn main() -> ExitCode {
    let (result, status) = match run() {
        Ok(result) => (result, ExitCode::SUCCESS),
        Err(reason) => (json!({"valid": false, "reason": reason}), ExitCode::FAILURE),
    };
    let mut stdout = io::stdout().lock();
    if serde_json::to_writer(&mut stdout, &result).is_err()
        || stdout.write_all(b"\n").is_err()
        || stdout.flush().is_err()
    {
        return ExitCode::FAILURE;
    }
    status
}

#[cfg(test)]
mod tests {
    use super::*;
    use base64::engine::general_purpose::STANDARD;

    fn request() -> Value {
        let vector: Value =
            serde_json::from_str(include_str!("../../vectors/cloudos-paid-v1.json")).unwrap();
        let public_key = STANDARD
            .decode(vector["public_key_b64"].as_str().unwrap())
            .unwrap();
        json!({
            "token": vector["token"],
            "pinned_public_key_b64url": URL_SAFE_NO_PAD.encode(public_key),
            "expected_kid": "test-paid-v1",
            "expected_server": "ed25519:test-paid-device",
            "expected_organization_id": "test-paid-org",
            "expected_license_id": "test-paid-license",
            "expected_activation_id": "test-paid-activation",
            "last_trusted_unix_time": 1800000000,
            "minimum_sequence": 3,
            "known_revoked": false
        })
    }

    fn verify(value: &Value, now: i64) -> Result<Value, &'static str> {
        verify_frame(&serde_json::to_vec(value).unwrap(), now)
    }

    #[test]
    fn shared_signed_paid_vector_exposes_only_verified_policy() {
        let request = request();
        let result = verify(&request, 1800000000).unwrap();
        assert_eq!(
            result,
            json!({
                "valid": true,
                "plan": "professional",
                "features": {"hosting": true},
                "limits": {"nodes": 1},
                "expires_at": 1800000300,
                "sequence": 3,
                "observed_at": 1800000000
            })
        );
        assert_eq!(verify(&request, 1800000300), Err("KSLP_EXPIRED"));
    }

    #[test]
    fn rejects_untrusted_context_replay_revocation_and_extra_input() {
        for (field, value, reason) in [
            (
                "expected_organization_id",
                json!("foreign"),
                "KSLP_ACTIVATION_CONFLICT",
            ),
            ("expected_server", json!("foreign"), "KSLP_SERVER_MISMATCH"),
            ("minimum_sequence", json!(4), "KSLP_REPLAY"),
            ("known_revoked", json!(true), "KSLP_REVOKED"),
            (
                "last_trusted_unix_time",
                json!(1800000006),
                "KSLP_CLOCK_ROLLBACK",
            ),
            ("pinned_public_key_b64url", json!("bad"), "KSLP_UNKNOWN_KID"),
            ("expected_activation_id", json!(""), "KSLP_MALFORMED"),
            ("unknown_option", json!(true), "KSLP_MALFORMED"),
        ] {
            let mut request = request();
            request[field] = value;
            assert_eq!(verify(&request, 1800000000), Err(reason));
        }
        assert_eq!(
            verify_frame(&vec![b' '; MAX_FRAME_BYTES + 1], 1800000000),
            Err("KSLP_MALFORMED")
        );
    }
}
