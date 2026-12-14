# Message Queue Retry for Magento 2

<p>
  <picture>
    <source media="(prefers-reduced-motion: no-preference)" srcset="docs/images/queue-retry-hero.svg">
    <img src="docs/images/queue-retry-hero.png" alt="Three envelopes show a failed delivery, a timed delay and a successful retry on a conveyor" width="1280">
  </picture>
</p>

[![Test Extension](https://github.com/run-as-root/magento2-message-queue-retry/actions/workflows/test_extension.yml/badge.svg?branch=develop)](https://github.com/run-as-root/magento2-message-queue-retry/actions/workflows/test_extension.yml)
[![Packagist](https://img.shields.io/packagist/v/run-as-root/magento2-message-queue-retry?label=Packagist)](https://packagist.org/packages/run-as-root/magento2-message-queue-retry)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENCE)

Retry failed RabbitMQ messages after a delay. Set a limit for each Magento topic. When a message runs out of retries, the module saves its original body and the last error so you can inspect it in the Admin and requeue it after fixing the cause.

[Install](#installation) · [Configure a topic](#configure-a-topic) · [Recover messages](#recover-failed-messages) · [Troubleshooting](#troubleshooting) · [Contribute](#contributing)

## How retries work

Suppose an ERP is offline when Magento tries to export an order. With a five-minute delay and `retryLimit="3"`, the consumer gets **one initial attempt and three retries**.

1. On failure, Magento rejects the message. RabbitMQ routes it to a delay queue through a [dead-letter exchange](https://www.rabbitmq.com/docs/dlx).
2. When the message expires in the delay queue, RabbitMQ routes it back to the original queue. A successful delivery ends the cycle.
3. If the third retry also fails, the module saves the message in `run_as_root_queue_error_message` and acknowledges the delivery. RabbitMQ stops retrying it.

See the [message flow](docs/flow.png) or read the [order export walkthrough](https://dev.to/run_as_root/preventing-transaction-loss-unleashing-the-power-of-resilient-transactions-with-rabbitmq-dead-letter-exchanges-in-magento-2-8h0).

## Installation

Use PHP 8.1+ with a compatible Magento Open Source 2.4.5+ or Mage-OS installation. You need RabbitMQ, an asynchronous consumer on the `amqp` connection and Magento cron for cleanup. The MySQL queue adapter is unsupported.

```sh
composer require run-as-root/magento2-message-queue-retry
bin/magento module:enable RunAsRoot_MessageQueueRetry
bin/magento setup:upgrade
```

**Upgrading from 3.0.3 or earlier** — the skip marker now applies only to enabled AMQP topics with a retry limit. Custom Admin integrations must use POST with a form key for requeue and bulk actions. Download remains available via GET.

## Configure a topic

This example adds retries to an existing `erp_order_export` consumer. Use a [dedicated exchange, topic and queue](docs/queue-requirement.png) for each retry path. A shared exchange with multiple consumers, such as the default `magento` exchange, falls outside this setup.

> [!WARNING]
> RabbitMQ keeps routing messages even when the module is disabled. Without both a positive retry limit and **Enable delay queue** set to **Yes**, a failing message can loop indefinitely. Pause the affected consumers until setup is complete.

### 1. Set the retry limit

In the module that owns the consumer, add `etc/queue_retry.xml`. Set `retryLimit` to a positive integer on the **original topic**. You can list several topics in one file.

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:RunAsRoot:module:RunAsRoot_MessageQueueRetry:/etc/queue_retry.xsd">
    <topic name="erp_order_export" retryLimit="3"/>
</config>
```

### 2. Route rejected messages through the delay queue

Merge these entries into the same module's [message queue configuration](https://developer.adobe.com/commerce/php/development/components/message-queues/configuration/). Keep the original consumer and its request type. The delay queue has **no consumer**.

<details>
<summary>Show the topic, publisher and topology XML</summary>

In `etc/communication.xml`, declare both topics.

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Communication/etc/communication.xsd">
    <topic name="erp_order_export" request="string"/>
    <topic name="erp_order_export_delay" request="string"/>
</config>
```

In `etc/queue_publisher.xml`, point the publisher at the original exchange. The Admin uses this mapping when you requeue a message.

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework-message-queue:etc/publisher.xsd">
    <publisher topic="erp_order_export">
        <connection name="amqp" exchange="erp_order_export"/>
    </publisher>
</config>
```

In `etc/queue_topology.xml`, route rejections to the delay queue and expired messages back to the original queue. The `x-message-ttl` value is in milliseconds. Here `300000` means five minutes.

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework-message-queue:etc/topology.xsd">
    <exchange name="erp_order_export" connection="amqp" type="topic">
        <binding id="erp_order_export" topic="erp_order_export"
                 destinationType="queue" destination="erp_order_export">
            <arguments>
                <argument name="x-dead-letter-exchange" xsi:type="string">erp_order_export_delay</argument>
                <argument name="x-dead-letter-routing-key" xsi:type="string">erp_order_export_delay</argument>
            </arguments>
        </binding>
    </exchange>
    <exchange name="erp_order_export_delay" connection="amqp" type="topic">
        <binding id="erp_order_export_delay" topic="erp_order_export_delay"
                 destinationType="queue" destination="erp_order_export_delay">
            <arguments>
                <argument name="x-dead-letter-exchange" xsi:type="string">erp_order_export</argument>
                <argument name="x-dead-letter-routing-key" xsi:type="string">erp_order_export</argument>
                <argument name="x-message-ttl" xsi:type="number">300000</argument>
            </arguments>
        </binding>
    </exchange>
</config>
```

</details>

**Existing queues** need a migration plan. RabbitMQ [rejects declarations with incompatible arguments](https://www.rabbitmq.com/docs/queues#property-equivalence). Drain or migrate pending deliveries before replacing a queue. Never delete a populated queue to apply these settings.

### 3. Deploy and enable retries

Run `bin/magento setup:upgrade` after adding the XML. In **Stores → Configuration → Run As Root → Message Queue Retry**, choose **Default Config**, set **Enable delay queue** to **Yes** and save. Run `bin/magento cache:clean config` and restart the affected consumers.

**Days to keep failed messages** defaults to 30. The `run_as_root_clean_old_queue_error_messages` job runs daily at 02:00 in the default cron group. It deletes older saved messages even when retries are disabled.

![Message Queue Retry enabled with 30 days of retention, 1440 × 800](docs/module-configuration.png)

### Skip a retry

For a permanent failure, include the exact marker `MESSAGE_QUEUE_SKIP_RETRY` in the exception message. On an enabled topic with a retry limit, this **acknowledges the message immediately and saves no copy**, even on the first attempt. Only use it when discarding the message is safe.

## Recover failed messages

Open **run-as-root → Manage queue error messages**. Filter by topic, failure description or date. **Total Retries** excludes the initial delivery. The grid previews the first 100 characters of the body.

![Queue Error Messages with six failures and the Requeue and Download actions, 1440 × 800](docs/messages-grid.png)

- **Download** saves the full original JSON body.
- **Requeue** publishes the original body to the topic with a new message ID and a fresh retry count. It removes the saved row after the publish call returns. Check for partial work in the downstream system before replaying an order.
- **Actions → Requeue** and **Actions → Delete** apply to the selected rows. Deletion is permanent.

<details>
<summary>See the requeue confirmation and the result of a bulk requeue</summary>

![Single-message confirmation, 1440 × 800](docs/images/admin-requeue.png)
![Two selected messages requeued, leaving four failures, 1280 × 800](docs/images/admin-requeued.png)

</details>

The screenshots use synthetic data on Magento Open Source 2.4.9. Restrict [Admin role permissions](docs/acl.png) to the people who need access to message bodies and recovery actions.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| The message returns indefinitely | Check the global enable flag and the exact topic name in `queue_retry.xml`. Refresh the config cache and restart long-running consumers. |
| A rejected message never returns | Check the two exchanges, bindings, routing keys and delay queue TTL in RabbitMQ. Confirm that only the original queue has a consumer. |
| The topology installer reports `PRECONDITION_FAILED` | Compare the existing queue arguments with the XML before deploying a change. See [issue #42](https://github.com/run-as-root/magento2-message-queue-retry/issues/42). |
| Requeue fails | Check the topic's `amqp` publisher and exchange, then verify the consumer is running. |

## Contributing

Run the module checks from this checkout.

```sh
composer install
composer test
composer phpstan
composer sniffer
composer mess-detector
composer sniffer:php8.1
```

[CI](.github/workflows/test_extension.yml) runs unit and static checks on PHP 8.2–8.5. [Graycore Check Extension](https://github.com/graycoreio/github-actions-magento2) compiles the module and runs the [Magento integration test](Test/Integration) on supported Magento versions. The test uses Magento's AMQP queue with a simulated channel and a real test database.

To run it locally, install the module in a Magento checkout configured for integration tests with a dedicated test database. From `dev/tests/integration`, run

```sh
../../../vendor/bin/phpunit -c phpunit.xml.dist ../../../vendor/run-as-root/magento2-message-queue-retry/Test/Integration
```

## License

[MIT](LICENCE)
