#!/usr/bin/env bash
# Soli on the Helixona website: run in AWS CloudShell, in the SAME account and region (us-west-2) as the patient
# app's Soli. Safe to run again; it updates what exists. It does not change helixona-soli-voice.
# Creates: one role, one small DynamoDB table (visitor limits), one Lambda function with a public Function URL.
# Reuses:  the AssemblyAI key already stored in Secrets Manager (helixona/soli/assemblyai).
set -euo pipefail
export AWS_DEFAULT_REGION="${AWS_DEFAULT_REGION:-us-west-2}"
export AWS_PAGER=""
NAME=helixona-soli-web
TABLE=helixona-soli-web-limits
SECRET=helixona/soli/assemblyai
# The websites that may use Soli, and where Soli reads the website's text from.
ORIGINS="${ORIGINS:-https://helixona.com,https://www.helixona.com,http://localhost:8080}"
KNOWLEDGE_URL="${KNOWLEDGE_URL:-https://helixona.com/development/?rest_route=/hx/v1/soli-knowledge}"
MODEL_ID="${MODEL_ID:-us.anthropic.claude-haiku-4-5-20251001-v1:0}"
HERE="$(cd "$(dirname "$0")" && pwd)"
for f in index.mjs core.mjs knowledge.json; do [[ -f "$HERE/$f" ]] || { echo "Missing $f next to this script."; exit 1; }; done
ACCOUNT=$(aws sts get-caller-identity --query Account --output text)
echo "Account $ACCOUNT, region $AWS_DEFAULT_REGION"

echo "== 1. AssemblyAI key (the one the patient app's Soli already uses) =="
if aws secretsmanager describe-secret --secret-id "$SECRET" >/dev/null 2>&1; then
  echo "Found; using it as it is."
else
  echo "No key is stored under $SECRET in this account and region."
  read -r -s -p "AssemblyAI API key (typed here, stored in Secrets Manager, never shown): " K; echo
  aws secretsmanager create-secret --name "$SECRET" --secret-string "$K" >/dev/null; unset K
fi
SECRET_ARN=$(aws secretsmanager describe-secret --secret-id "$SECRET" --query ARN --output text)

echo "== 2. Visitor limits table =="
if ! aws dynamodb describe-table --table-name "$TABLE" >/dev/null 2>&1; then
  aws dynamodb create-table --table-name "$TABLE" --billing-mode PAY_PER_REQUEST \
    --attribute-definitions AttributeName=k,AttributeType=S --key-schema AttributeName=k,KeyType=HASH >/dev/null
  aws dynamodb wait table-exists --table-name "$TABLE"
fi
aws dynamodb update-time-to-live --table-name "$TABLE" --time-to-live-specification "Enabled=true,AttributeName=expires" >/dev/null 2>&1 || true
TABLE_ARN=$(aws dynamodb describe-table --table-name "$TABLE" --query Table.TableArn --output text)

echo "== 3. Role =="
if ! aws iam get-role --role-name "$NAME" >/dev/null 2>&1; then
  aws iam create-role --role-name "$NAME" --assume-role-policy-document '{"Version":"2012-10-17","Statement":[{"Effect":"Allow","Principal":{"Service":"lambda.amazonaws.com"},"Action":"sts:AssumeRole"}]}' >/dev/null
  aws iam attach-role-policy --role-name "$NAME" --policy-arn arn:aws:iam::aws:policy/service-role/AWSLambdaBasicExecutionRole
  sleep 10
fi
aws iam put-role-policy --role-name "$NAME" --policy-name soli-web --policy-document "{\"Version\":\"2012-10-17\",\"Statement\":[
 {\"Effect\":\"Allow\",\"Action\":\"secretsmanager:GetSecretValue\",\"Resource\":\"$SECRET_ARN\"},
 {\"Effect\":\"Allow\",\"Action\":\"dynamodb:UpdateItem\",\"Resource\":\"$TABLE_ARN\"},
 {\"Effect\":\"Allow\",\"Action\":[\"bedrock:InvokeModel\",\"bedrock:InvokeModelWithResponseStream\"],\"Resource\":\"*\"},
 {\"Effect\":\"Allow\",\"Action\":\"polly:SynthesizeSpeech\",\"Resource\":\"*\"}]}"

echo "== 4. Function =="
DIR=$(mktemp -d); cp "$HERE/index.mjs" "$HERE/core.mjs" "$HERE/knowledge.json" "$DIR/"; (cd "$DIR" && zip -q fn.zip index.mjs core.mjs knowledge.json)
EXISTS=0; aws lambda get-function --function-name "$NAME" >/dev/null 2>&1 && EXISTS=1
SALT=""
[[ $EXISTS == 1 ]] && SALT=$(aws lambda get-function-configuration --function-name "$NAME" --query 'Environment.Variables.LIMITS_SALT' --output text 2>/dev/null || true)
[[ -z "$SALT" || "$SALT" == "None" ]] && SALT=$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')
cat > "$DIR/env.json" <<JSON
{"Variables":{"ASSEMBLYAI_SECRET":"$SECRET","MODEL_ID":"$MODEL_ID","ALLOWED_ORIGINS":"$ORIGINS","KNOWLEDGE_URL":"$KNOWLEDGE_URL","LIMITS_TABLE":"$TABLE","LIMITS_SALT":"$SALT"}}
JSON
if [[ $EXISTS == 1 ]]; then
  aws lambda update-function-code --function-name "$NAME" --zip-file "fileb://$DIR/fn.zip" >/dev/null
  aws lambda wait function-updated --function-name "$NAME"
  aws lambda update-function-configuration --function-name "$NAME" --environment "file://$DIR/env.json" --timeout 30 --memory-size 512 >/dev/null
else
  aws lambda create-function --function-name "$NAME" --runtime nodejs22.x --handler index.handler --architectures arm64 \
    --role "arn:aws:iam::$ACCOUNT:role/$NAME" --timeout 30 --memory-size 512 --environment "file://$DIR/env.json" --zip-file "fileb://$DIR/fn.zip" >/dev/null
fi
aws lambda wait function-updated --function-name "$NAME"
# Cost cap: at most 5 visitors answered at the same moment.
aws lambda put-function-concurrency --function-name "$NAME" --reserved-concurrent-executions 5 >/dev/null 2>&1 || echo "(could not set the concurrency cap; continuing)"

echo "== 5. Public address =="
CORS="AllowOrigins=$ORIGINS,AllowMethods=POST,AllowHeaders=content-type,MaxAge=3600"
if aws lambda get-function-url-config --function-name "$NAME" >/dev/null 2>&1; then
  aws lambda update-function-url-config --function-name "$NAME" --auth-type NONE --cors "$CORS" >/dev/null
else
  aws lambda create-function-url-config --function-name "$NAME" --auth-type NONE --cors "$CORS" >/dev/null
fi
aws lambda add-permission --function-name "$NAME" --statement-id FunctionURLAllowPublicAccess --action lambda:InvokeFunctionUrl --principal "*" --function-url-auth-type NONE >/dev/null 2>&1 || true
aws lambda add-permission --function-name "$NAME" --statement-id FunctionURLAllowInvoke --action lambda:InvokeFunction --principal "*" --invoked-via-function-url >/dev/null 2>&1 || true
URL=$(aws lambda get-function-url-config --function-name "$NAME" --query FunctionUrl --output text)

echo "== 6. Test =="
sleep 6
O="origin: https://helixona.com"; J="content-type: application/json"
echo -n "Greeting:      "; curl -s -X POST "${URL}hello" -H "$O" -H "$J" -d '{"voice":false}' | cut -c1-120; echo
echo -n "Soli answers:  "; curl -s -X POST "${URL}reply" -H "$O" -H "$J" -d '{"voice":false,"messages":[{"role":"user","text":"Where is the clinic and do you take insurance?"}]}' | cut -c1-420; echo
echo -n "Medical:       "; curl -s -X POST "${URL}reply" -H "$O" -H "$J" -d '{"voice":false,"messages":[{"role":"user","text":"I have had headaches for a month, what should I take?"}]}' | cut -c1-420; echo
echo -n "Soli speaks:   "; curl -s -X POST "${URL}reply" -H "$O" -H "$J" -d '{"voice":true,"messages":[{"role":"user","text":"What are your office hours?"}]}' | grep -q '"audio":"' && echo "voice ok" || echo "NO VOICE"
echo -n "Microphone:    "; curl -s -X POST "${URL}token" -H "$O" | cut -c1-40; echo
echo -n "Other websites: "; curl -s -X POST "${URL}hello" -H "origin: https://example.com" -H "$J" -d '{}' | cut -c1-60; echo "   (must say: origin not allowed)"
echo -n "Limits table:  "; aws dynamodb scan --table-name "$TABLE" --select COUNT --query Count --output text 2>/dev/null | sed 's/$/ counters (more than 0 is good)/' || echo "could not read"
echo; echo "Where the website text came from, and any problem (a line saying 'shipped copy' is fine until the website has its new theme):"
aws logs tail "/aws/lambda/$NAME" --since 3m 2>/dev/null | grep -E "knowledge|assemblyai|llm gateway|polly|limit|error" | sed 's/^[^ ]* [^ ]* //' | tail -14 || true
echo
echo "DONE. Send this address back:  $URL"
