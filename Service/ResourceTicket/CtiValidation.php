<?php

namespace VersoBit\ResourceTickets\Service\ResourceTicket;

use XF\Service\AbstractService;

class CtiValidation extends AbstractService
{
    protected const ADDON_ID = 'VersoBit/XFRMCTIFileValidation';

    public function getSubmissionBbCode($resource, $update = null): string
    {
        if (!$this->isIntegrationAvailable())
        {
            return '';
        }

        try
        {
            $validation = $this->getLatestValidation($resource, $update);
            if ($validation)
            {
                if (!$this->isValidationRelevantToSubmission($validation, $update))
                {
                    return '';
                }

                $bbCode = $this->formatValidation($validation);

                return trim($bbCode, " \n\r\t\v\0");
            }

            $bbCode = $this->getFormattedBbCodeForSubmission($resource, $update);

            return trim($bbCode, " \n\r\t\v\0");
        }
        catch (\Throwable $e)
        {
            \XF::logError('[VersoBit ResourceTickets] CTI validation integration failed: ' . $e->getMessage(), false);

            return '';
        }
    }

    protected function getFormattedBbCodeForSubmission($resource, $update = null): string
    {
        $resourceVersionId = $this->getResourceVersionId($resource, $update);

        foreach ($this->getIntegrationObjects() AS $object)
        {
            if ($resourceVersionId)
            {
                foreach ([
                    'getLatestTicketBbCodeForResourceVersionId',
                    'getLatestValidationTicketBbCodeForResourceVersionId',
                    'getTicketBbCodeForResourceVersionId',
                    'formatTicketBbCodeForResourceVersionId',
                    'getLatestStaffBbCodeForResourceVersionId',
                    'getLatestValidationStaffBbCodeForResourceVersionId',
                    'getStaffBbCodeForResourceVersionId',
                    'formatStaffBbCodeForResourceVersionId'
                ] AS $method)
                {
                    $bbCode = $this->callStringMethod($object, $method, [$resourceVersionId]);
                    if ($bbCode !== '')
                    {
                        return $bbCode;
                    }
                }
            }

            if ($resource)
            {
                foreach ([
                    'getLatestTicketBbCodeForResource',
                    'getLatestValidationTicketBbCodeForResource',
                    'getTicketBbCodeForResource',
                    'formatTicketBbCodeForResource',
                    'getLatestStaffBbCodeForResource',
                    'getLatestValidationStaffBbCodeForResource',
                    'getStaffBbCodeForResource',
                    'formatStaffBbCodeForResource'
                ] AS $method)
                {
                    $bbCode = $this->callStringMethod($object, $method, [$resource]);
                    if ($bbCode !== '')
                    {
                        return $bbCode;
                    }
                }
            }
        }

        return '';
    }

    protected function getLatestValidation($resource, $update = null)
    {
        $resourceVersionId = $this->getResourceVersionId($resource, $update);

        foreach ($this->getIntegrationObjects() AS $object)
        {
            if ($resourceVersionId)
            {
                foreach ([
                    'getLatestValidationByResourceVersionId',
                    'getLatestValidationForResourceVersionId',
                    'getLatestForResourceVersionId',
                    'findLatestValidationForResourceVersionId'
                ] AS $method)
                {
                    $validation = $this->callObjectMethod($object, $method, [$resourceVersionId]);
                    if ($validation)
                    {
                        return $validation;
                    }
                }
            }

            if ($resource)
            {
                foreach ([
                    'getLatestValidationByResource',
                    'getLatestValidationForResource',
                    'getLatestForResource',
                    'findLatestValidationForResource'
                ] AS $method)
                {
                    $validation = $this->callObjectMethod($object, $method, [$resource]);
                    if ($validation)
                    {
                        return $validation;
                    }
                }
            }
        }

        return null;
    }

    protected function isValidationRelevantToSubmission($validation, $update = null): bool
    {
        if (!$update)
        {
            return true;
        }

        $validationDate = (int) $this->getValidationValue($validation, ['validation_date', 'date']);
        $updateDate = (int) $this->getEntityValue($update, 'post_date');

        if (!$validationDate || !$updateDate)
        {
            return true;
        }

        return $validationDate >= ($updateDate - 300);
    }

    protected function formatValidation($validation): string
    {
        foreach ($this->getIntegrationObjects() AS $object)
        {
            foreach ([
                'getTicketBbCodeForValidation',
                'formatTicketBbCodeForValidation',
                'formatTicketBbCode',
                'getValidationTicketBbCode',
                'getStaffBbCodeForValidation',
                'formatStaffBbCodeForValidation',
                'formatStaffBbCode',
                'getValidationStaffBbCode'
            ] AS $method)
            {
                $bbCode = $this->callStringMethod($object, $method, [$validation]);
                if ($bbCode !== '')
                {
                    return $bbCode;
                }
            }
        }

        foreach (['getStaffBbCode', 'toStaffBbCode', 'getStaffBbCodeOutput'] AS $method)
        {
            $bbCode = $this->callStringMethod($validation, $method);
            if ($bbCode !== '')
            {
                return $bbCode;
            }
        }

        return $this->formatValidationFallback($validation);
    }

    protected function formatValidationFallback($validation): string
    {
        $textOutput = $this->getValidationValue($validation, ['textOutput', 'text_output', 'output', 'readable_output']);
        if ($textOutput === null || $textOutput === '')
        {
            return '';
        }

        $status = $this->getValidationValue($validation, ['status', 'status_code', 'result_status']);
        $summary = $this->getValidationValue($validation, ['summary', 'result_summary']);

        $lines = [
            '[B]' . $this->phraseText('vb_resourcetickets_cti_validation_heading') . '[/B]'
        ];

        if ($status !== null && $status !== '')
        {
            $lines[] = $this->phraseText('vb_resourcetickets_cti_validation_status', [
                'status' => $this->bbCodeText($this->statusText($status))
            ]);
        }

        if ($summary !== null && $summary !== '')
        {
            $lines[] = $this->phraseText('vb_resourcetickets_cti_validation_summary', [
                'summary' => $this->bbCodeText((string) $summary)
            ]);
        }

        $lines[] = '[CODE]' . $this->sanitizeCodeBlockText((string) $textOutput) . '[/CODE]';

        return implode("\n", $lines);
    }

    protected function getIntegrationObjects(): array
    {
        $objects = [];

        foreach ([
            'VersoBit\XFRMCTIFileValidation:Validation',
            'VersoBit\XFRMCTIFileValidation:CtiValidation',
            'VersoBit\XFRMCTIFileValidation:ResourceValidation',
            'VersoBit\XFRMCTIFileValidation:ResourceVersionValidation'
        ] AS $identifier)
        {
            try
            {
                $objects[] = \XF::repository($identifier);
            }
            catch (\Throwable $e) {}
        }

        foreach ([
            'VersoBit\XFRMCTIFileValidation:Validation\Formatter',
            'VersoBit\XFRMCTIFileValidation:CtiValidation\Formatter',
            'VersoBit\XFRMCTIFileValidation:ResourceValidation\Formatter',
            'VersoBit\XFRMCTIFileValidation:ResourceVersionValidation\Formatter'
        ] AS $identifier)
        {
            try
            {
                $objects[] = $this->app->service($identifier);
            }
            catch (\Throwable $e) {}
        }

        return $objects;
    }

    protected function isIntegrationAvailable(): bool
    {
        if (is_callable(['XF', 'isAddOnActive']))
        {
            try
            {
                return (bool) \XF::isAddOnActive(self::ADDON_ID);
            }
            catch (\Throwable $e) {}
        }

        foreach ([
            'VersoBit\XFRMCTIFileValidation\Repository\Validation',
            'VersoBit\XFRMCTIFileValidation\Service\Validation\Formatter'
        ] AS $class)
        {
            if (class_exists($class))
            {
                return true;
            }
        }

        return false;
    }

    protected function callStringMethod($object, string $method, array $args = []): string
    {
        if (!is_callable([$object, $method]))
        {
            return '';
        }

        $value = $object->{$method}(...$args);

        return is_string($value) ? trim($value, " \n\r\t\v\0") : '';
    }

    protected function callObjectMethod($object, string $method, array $args = [])
    {
        if (!is_callable([$object, $method]))
        {
            return null;
        }

        $value = $object->{$method}(...$args);

        if (is_object($value) && is_callable([$value, 'fetchOne']))
        {
            return $value->fetchOne();
        }

        return (is_object($value) || is_array($value)) ? $value : null;
    }

    protected function getResourceVersionId($resource, $update = null): int
    {
        foreach ([$update, $resource] AS $entity)
        {
            if (!$entity)
            {
                continue;
            }

            foreach (['resource_version_id', 'current_version_id', 'version_id'] AS $field)
            {
                $value = $this->getEntityValue($entity, $field);
                if ($value)
                {
                    return (int) $value;
                }
            }

            foreach (['Version', 'ResourceVersion', 'CurrentVersion'] AS $relation)
            {
                $version = $this->getEntityValue($entity, $relation);
                $value = $this->getEntityValue($version, 'resource_version_id');
                if ($value)
                {
                    return (int) $value;
                }
            }
        }

        return 0;
    }

    protected function getValidationValue($validation, array $keys)
    {
        foreach ($keys AS $key)
        {
            $value = $this->getEntityValue($validation, $key);
            if ($value !== null && $value !== '')
            {
                return $value;
            }
        }

        $json = $this->getEntityValue($validation, 'json');
        if (!$json)
        {
            $json = $this->getEntityValue($validation, 'result_json');
        }

        if (is_string($json))
        {
            $json = json_decode($json, true);
        }

        if (is_array($json))
        {
            foreach ($keys AS $key)
            {
                if (array_key_exists($key, $json) && $json[$key] !== null && $json[$key] !== '')
                {
                    return $json[$key];
                }
            }
        }

        return null;
    }

    protected function getEntityValue($entity, string $key, $default = null)
    {
        if (!$entity)
        {
            return $default;
        }

        try
        {
            if (is_array($entity))
            {
                return array_key_exists($key, $entity) ? $entity[$key] : $default;
            }

            if (is_object($entity) && is_callable([$entity, 'isValidColumn']) && !$entity->isValidColumn($key))
            {
                if (!is_callable([$entity, 'getRelation']) || !is_callable([$entity, 'isValidRelation']) || !$entity->isValidRelation($key))
                {
                    return $default;
                }
            }

            if (is_object($entity) && is_callable([$entity, 'getValue']))
            {
                return $entity->getValue($key);
            }

            if (is_object($entity) && (isset($entity->{$key}) || property_exists($entity, $key)))
            {
                return $entity->{$key};
            }

            return $default;
        }
        catch (\Throwable $e)
        {
            try
            {
                if (is_object($entity) && is_callable([$entity, 'getRelation']) && is_callable([$entity, 'isValidRelation']) && $entity->isValidRelation($key))
                {
                    return $entity->getRelation($key);
                }
            }
            catch (\Throwable $e) {}

            return $default;
        }
    }

    protected function statusText($status): string
    {
        $statusId = is_numeric($status) ? (int) $status : null;

        switch ($statusId)
        {
            case 0:
                return 'pass (0)';

            case 1:
                return 'warnings allowed (1)';

            case 2:
                return 'error/block (2)';

            case 3:
                return 'tool failure/block (3)';
        }

        return (string) $status;
    }

    protected function sanitizeCodeBlockText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return preg_replace('/\[\/CODE\]/i', '[/ CODE]', $text);
    }

    protected function bbCodeText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return str_replace(['[', ']'], ['&#91;', '&#93;'], $text);
    }

    protected function phraseText(string $phrase, array $params = []): string
    {
        return html_entity_decode((string) \XF::phrase($phrase, $params)->render('raw'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
