use base64::{Engine as _, engine::general_purpose::URL_SAFE_NO_PAD};
use ed25519_dalek::{Signer, SigningKey};
use serde_json::{Value, json};
use std::io::Write;
use std::process::{Command, Stdio};
use std::time::{SystemTime, UNIX_EPOCH};

fn unix_now() -> i64 {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap()
        .as_secs() as i64
}

fn signed_request() -> Value {
    // Synthetic fixture only; never a deployment or issuer key.
    let key = SigningKey::from_bytes(&[13u8; 32]);
    let now = unix_now();
    let header = json!({"alg": "EdDSA", "kid": "test-cli-v1", "typ": "KSLP-v1"});
    let claims = json!({
        "activation_id": "test-cli-activation",
        "aud": "kmj-cloudos",
        "customer_id": "test-cli-org",
        "exp": now + 300,
        "features": {"hosting": true},
        "grace_until": null,
        "iat": now,
        "jti": "test-cli-jti",
        "kid": "test-cli-v1",
        "license_id": "test-cli-license",
        "limits": {"nodes": 1},
        "nbf": now - 5,
        "nonce": "test-cli-nonce",
        "plan": "professional",
        "product": "KMJ_CLOUDOS",
        "protocol_version": "KSLP-v1",
        "sequence": 3,
        "server_identity": "ed25519:test-cli-device"
    });
    let header = URL_SAFE_NO_PAD.encode(serde_json::to_vec(&header).unwrap());
    let payload = URL_SAFE_NO_PAD.encode(serde_json::to_vec(&claims).unwrap());
    let message = format!("{header}.{payload}");
    let signature = key.sign(message.as_bytes());
    let token = format!("{message}.{}", URL_SAFE_NO_PAD.encode(signature.to_bytes()));

    json!({
        "token": token,
        "pinned_public_key_b64url": URL_SAFE_NO_PAD.encode(key.verifying_key().to_bytes()),
        "expected_kid": "test-cli-v1",
        "expected_server": "ed25519:test-cli-device",
        "expected_organization_id": "test-cli-org",
        "expected_license_id": "test-cli-license",
        "expected_activation_id": "test-cli-activation",
        "last_trusted_unix_time": now,
        "minimum_sequence": 3,
        "known_revoked": false
    })
}

fn invoke(frame: &[u8]) -> (bool, Value, String) {
    let mut process = Command::new(env!("CARGO_BIN_EXE_kslp-paid-verify"))
        .stdin(Stdio::piped())
        .stdout(Stdio::piped())
        .stderr(Stdio::piped())
        .spawn()
        .unwrap();
    process.stdin.take().unwrap().write_all(frame).unwrap();
    let output = process.wait_with_output().unwrap();
    assert!(output.stderr.is_empty());
    let stdout = String::from_utf8(output.stdout).unwrap();
    let receipt = serde_json::from_str(&stdout).unwrap();
    (output.status.success(), receipt, stdout)
}

#[test]
fn actual_native_process_accepts_only_the_pinned_signed_policy() {
    let mut request = signed_request();
    let (success, receipt, stdout) = invoke(&serde_json::to_vec(&request).unwrap());
    assert!(success);
    assert_eq!(receipt["valid"], true);
    assert_eq!(receipt["plan"], "professional");
    assert_eq!(receipt["sequence"], 3);
    assert_eq!(receipt["features"], json!({"hosting": true}));
    assert_eq!(receipt["limits"], json!({"nodes": 1}));
    assert!(!stdout.contains(request["token"].as_str().unwrap()));
    assert!(!stdout.contains("test-cli-org"));
    assert!(!stdout.contains("test-cli-device"));
    assert!(!stdout.contains("test-cli-license"));
    assert!(!stdout.contains("test-cli-activation"));

    request["expected_organization_id"] = json!("foreign");
    let (success, receipt, stdout) = invoke(&serde_json::to_vec(&request).unwrap());
    assert!(!success);
    assert_eq!(
        receipt,
        json!({"valid": false, "reason": "KSLP_ACTIVATION_CONFLICT"})
    );
    assert!(!stdout.contains(request["token"].as_str().unwrap()));
}

#[test]
fn malformed_input_returns_fixed_reason_without_echo() {
    let (success, receipt, stdout) = invoke(b"invalid-private-input");
    assert!(!success);
    assert_eq!(receipt, json!({"valid": false, "reason": "KSLP_MALFORMED"}));
    assert!(!stdout.contains("invalid-private-input"));
}
