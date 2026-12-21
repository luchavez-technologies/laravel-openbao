---
title: Compared with others
sidebar_position: 12
---

# Compared with others

Every option below stores secrets safely. They differ in three things a Laravel app runs into: who changes the database password, how the app finds out it changed, and where the encryption key for customer data lives.

| | Rotates database passwords | Encrypts data without the key reaching your server | Where it runs | Licence |
|---|---|---|---|---|
| **OpenBao** (this package) | Yes, built in. The app reconnects by itself when a password changes. | Yes (transit) | Your own servers | MPL-2.0, free |
| **AWS Secrets Manager** | Yes: managed rotation for RDS master users, a Lambda function you deploy for anything else | Through AWS KMS, a separate service | AWS | Paid per secret and per API call |
| **AWS Parameter Store** | No: AWS points you to Secrets Manager for rotation | Through AWS KMS | AWS | Standard tier free, advanced tier paid |
| **Google Cloud Secret Manager** | No: a schedule sends a Pub/Sub message, and you write the rotation | Through Cloud KMS, a separate service | Google Cloud | Paid |
| **Azure Key Vault** | No for secrets: an Azure Function you write, started by Event Grid. Keys rotate natively. | Yes (keys) | Azure | Paid |
| **HashiCorp Vault** | Yes, built in | Yes (transit) | Your own servers, or HCP | Business Source License since August 2023 |
| **Infisical** | Yes; dynamic secrets are a paid feature, even self-hosted | Check their docs | Their cloud or your servers | MIT core, paid enterprise features |
| **Doppler** | Team plan and up; dynamic secrets on Enterprise | No | Their cloud only | Paid plans, free tier |
| **Laravel's `env:encrypt`** | No | No | An encrypted file in your repository | Part of Laravel |

Prices change, so this page links rather than quotes: [Secrets Manager](https://aws.amazon.com/secrets-manager/pricing/), [Systems Manager](https://aws.amazon.com/systems-manager/pricing/), [Secret Manager](https://cloud.google.com/secret-manager/pricing), [Key Vault](https://azure.microsoft.com/pricing/details/key-vault/), [Infisical](https://infisical.com/pricing), [Doppler](https://www.doppler.com/pricing).

## Rotation is only half the job

A rotated password helps only if the app picks it up. With most services, the new password lands in the store, and the app keeps the old one until it restarts or its cache expires. New connections fail in between.

This package closes that gap for OpenBao: the app asks OpenBao for the password when it connects, and when the database refuses it, the app fetches the new one and reconnects once (see [Database passwords](./database.md)). That part works only with OpenBao.

## When to pick something else

- **Your app already lives on AWS, Google Cloud or Azure, and you don't want to run a server.** Use that cloud's secret store. You give up the transit encryption and the self-healing reconnect, and keep one less thing to operate.
- **You run RDS and only need the master password rotated.** Secrets Manager's managed rotation does this without a Lambda function.
- **You need a vendor's support contract.** HashiCorp sells one for Vault. OpenBao is a Linux Foundation project, supported by its community.
- **You only need to keep `.env` out of plain sight in git.** Laravel's `env:encrypt` is enough, and needs nothing new.

## Why OpenBao

OpenBao is the open-source fork of HashiCorp Vault, started under the Linux Foundation after Vault moved to the Business Source License. It keeps Vault's API, so most Vault guides still apply. It runs anywhere: on one server, in Kubernetes, or next to your app in Docker. Nothing is billed per secret or per call.

This package is tested against OpenBao 2.6 and 2.7. It has not been tested against HashiCorp Vault.
