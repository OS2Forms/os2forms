<?php

namespace Drupal\os2forms_digital_post\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\Checkboxes;
use Drupal\os2forms_digital_post\Helper\MeMoHelper;
use Drupal\os2forms_digital_post\Helper\WebformHelperSF1601;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use ItkDev\Serviceplatformen\Service\SF1601\SF1601;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Digital Post Webform Handler.
 *
 * @WebformHandler(
 *   id = "digital_post_sf1601",
 *   label = @Translation("Digital post (sf1601)"),
 *   category = @Translation("Web services"),
 *   description = @Translation("Sends webform submission as digital post."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_UNLIMITED,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_IGNORED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 * )
 */
final class WebformHandlerSF1601 extends WebformHandlerBase {
  public const MEMO_MESSAGE = 'memo_message';
  public const MEMO_ACTIONS = 'memo_actions';
  public const TYPE = 'type';
  public const SENDER_LABEL = 'sender_label';
  public const MESSAGE_HEADER_LABEL = 'message_header_label';
  public const RECIPIENT_ELEMENT = 'recipient_element';
  public const ATTACHMENT_ELEMENT = 'attachment_element';
  public const SENDER_ADDRESS = 'sender_address';
  public const ATTACHMENT_ELEMENTS = 'attachment_elements';
  public const FILE_ELEMENT_TYPES = [
    'managed_file',
    'webform_document_file',
    'webform_image_file',
    'webform_audio_file',
    'webform_video_file',
  ];
  private const string ADDITIONAL = 'additional';
  private const string STATES = 'states';

  /**
   * Maximum length of sender label.
   */
  private const SENDER_LABEL_MAX_LENGTH = 64;

  /**
   * Maximum length of sender address.
   */
  private const SENDER_ADDRESS_MAX_LENGTH = 70;

  /**
   * Maximum length of header label.
   */
  private const MESSAGE_HEADER_LABEL_MAX_LENGTH = 128;

  /**
   * The webform helper.
   *
   * @var \Drupal\os2forms_digital_post\Helper\WebformHelperSF1601
   */
  protected WebformHelperSF1601 $helper;

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);

    $instance->helper = $container->get(WebformHelperSF1601::class);

    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return array<string, mixed>
   */
  public function defaultConfiguration() {
    return [
      'debug' => FALSE,
      self::ADDITIONAL => [
        self::STATES => [WebformSubmissionInterface::STATE_COMPLETED],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildConfigurationForm(array $form, FormStateInterface $formState) {
    $form[self::MEMO_MESSAGE] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Message'),
    ];

    $form[self::MEMO_MESSAGE][self::TYPE] = [
      '#type' => 'select',
      '#title' => $this->t('Type'),
      '#required' => TRUE,
      '#options' => [
        SF1601::TYPE_AUTOMATISK_VALG => SF1601::TYPE_AUTOMATISK_VALG,
        SF1601::TYPE_DIGITAL_POST => SF1601::TYPE_DIGITAL_POST,
        SF1601::TYPE_FYSISK_POST => SF1601::TYPE_FYSISK_POST,
      ],
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][self::TYPE] ?? SF1601::TYPE_AUTOMATISK_VALG,
    ];

    $availableElements = $this->getRecipientElements();
    $form[self::MEMO_MESSAGE][static::RECIPIENT_ELEMENT] = [
      '#type' => 'select',
      '#title' => $this->t('Element that contains the identifier (CPR or CVR) of the recipient'),
      '#required' => TRUE,
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][static::RECIPIENT_ELEMENT] ?? NULL,
      '#options' => $availableElements,
      '#empty_option' => $this->t('- Select -'),
    ];

    $availableElements = $this->getAttachmentElements();
    $form[self::MEMO_MESSAGE][static::ATTACHMENT_ELEMENT] = [
      '#type' => 'select',
      '#title' => $this->t('Element that contains the document to send'),
      '#required' => TRUE,
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][static::ATTACHMENT_ELEMENT] ?? NULL,
      '#options' => $availableElements,
      '#empty_option' => $this->t('- Select -'),
    ];

    $form[self::MEMO_MESSAGE][self::ATTACHMENT_ELEMENTS] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Elements whose files are attached to the digital post'),
      '#description' => $this->t('Files from the selected elements are attached to the digital post message only – never to physical mail. Only <a href=":url">file types accepted by Digital Post</a> are allowed. Any other file type makes the sending fail. The main document and attachments may total at most @size.', [
        ':url' => 'https://www.digitaliser.dk/digital-post/vejledninger/tilladte-filtyper-og-navne',
        '@size' => MeMoHelper::MAX_DOCUMENTS_SIZE,
      ]),
      '#options' => $this->getFileElements(),
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][self::ATTACHMENT_ELEMENTS] ?? [],
    ];

    $form[self::MEMO_MESSAGE][self::SENDER_LABEL] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sender label'),
      '#required' => TRUE,
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][self::SENDER_LABEL] ?? NULL,
      '#maxlength' => self::SENDER_LABEL_MAX_LENGTH,
    ];

    $form[self::MEMO_MESSAGE][self::MESSAGE_HEADER_LABEL] = [
      '#type' => 'textfield',
      '#title' => $this->t('Message header label'),
      '#required' => TRUE,
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][self::MESSAGE_HEADER_LABEL] ?? NULL,
      '#maxlength' => self::MESSAGE_HEADER_LABEL_MAX_LENGTH,
    ];

    $form[self::MEMO_MESSAGE][self::SENDER_ADDRESS] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sender address'),
      '#description' => $this->t('Optional sender address shown on the printed document. Displayed as a single line above the recipient name. Maximum @max characters.', ['@max' => self::SENDER_ADDRESS_MAX_LENGTH]),
      '#required' => FALSE,
      '#default_value' => $this->configuration[self::MEMO_MESSAGE][self::SENDER_ADDRESS] ?? NULL,
      '#maxlength' => self::SENDER_ADDRESS_MAX_LENGTH,
    ];

    $form[self::MEMO_ACTIONS] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Actions'),
      '#description' => $this->t('Remove an action by clearing %action and saving.', ['%action' => (string) $this->t('Action')]),
    ];

    $form[self::MEMO_ACTIONS]['message'] = [
      '#markup' => $this->t('<strong>Important</strong>: All action URLs must be absolute and secure, i.e. start with <code>https://</code>.'),
    ];

    $form[self::MEMO_ACTIONS]['actions'] = [
      '#type' => 'table',
    ];

    $actionOptions = MeMoHelper::getTranslatedActionNames();
    $actions = $this->configuration[self::MEMO_ACTIONS]['actions'] ?? [];
    for ($i = 0; $i <= count($actions); $i++) {
      $action = $actions[$i] ?? [];
      $form[self::MEMO_ACTIONS]['actions'][$i]['action'] = [
        '#type' => 'select',
        '#title' => $this->t('Action'),
        '#options' => $actionOptions,
        '#default_value' => $action['action'] ?? NULL,
        '#empty_value' => '',
      ];
      $form[self::MEMO_ACTIONS]['actions'][$i]['url'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Url'),
        '#default_value' => $action['url'] ?? NULL,
        '#states' => [
          'required' => [sprintf(':input[name="settings[memo_actions][actions][%d][action]"]', $i) => ['filled' => TRUE]],
        ],
      ];
      $form[self::MEMO_ACTIONS]['actions'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Label'),
        '#default_value' => $action['label'] ?? NULL,
        '#states' => [
          'required' => [sprintf(':input[name="settings[memo_actions][actions][%d][action]"]', $i) => ['filled' => TRUE]],
        ],
      ];
    }

    // Development.
    $form['development'] = [
      '#type' => 'details',
      '#title' => $this->t('Development settings'),
    ];

    $form['development']['debug'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable debugging'),
      '#description' => $this->t('If checked, every handler method invoked will be displayed onscreen to all users.'),
      '#return_value' => TRUE,
      '#default_value' => $this->configuration['debug'] ?? NULL,
    ];

    // Additional.
    // Lifted from EmailWebformHandler::buildConfigurationForm().
    $resultsDisabled = (bool) $this->getWebform()->getSetting('results_disabled');
    $form[self::ADDITIONAL] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Additional settings'),
    ];
    // Settings: States.
    $states = (array) ($this->configuration[self::ADDITIONAL][self::STATES] ?? NULL);
    $form[self::ADDITIONAL][self::STATES] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Run handler when …'),
      '#options' => [
        WebformSubmissionInterface::STATE_DRAFT_CREATED => $this->t('<b>draft is created</b>.'),
        WebformSubmissionInterface::STATE_DRAFT_UPDATED => $this->t('<b>draft is updated</b>.'),
        WebformSubmissionInterface::STATE_CONVERTED => $this->t('anonymous <b>submission is converted</b> to authenticated.'),
        WebformSubmissionInterface::STATE_COMPLETED => $this->t('<b>submission is completed</b>.'),
        WebformSubmissionInterface::STATE_UPDATED => $this->t('<b>submission is updated</b>.'),
        WebformSubmissionInterface::STATE_LOCKED => $this->t('<b>submission is locked</b>.'),
      ],
      '#access' => !$resultsDisabled,
      '#default_value' => $resultsDisabled ? [WebformSubmissionInterface::STATE_COMPLETED] : $states,
    ];

    return $this->setSettingsParents($form);
  }

  /**
   * Get recipient elements.
   *
   * @phpstan-return array<string, mixed>
   */
  private function getRecipientElements(): array {
    $elements = $this->getWebform()->getElementsDecodedAndFlattened();

    $elementTypes = [
      'textfield',
      'os2forms_nemid_company_cvr',
      'os2forms_nemid_company_cvr_fetch_data',
      'os2forms_nemid_cpr',
      'os2forms_person_lookup',
      'os2forms_mitid_child_other_guardian',
      // @todo Remove these when we remove the elements.
      'cpr_element',
      'cpr_value_element',
      'cvr_element',
      'cvr_value_element',
    ];

    $elements = array_filter(
      $elements,
      static function (array $element) use ($elementTypes) {
        return in_array($element['#type'], $elementTypes, TRUE);
      }
    );

    return array_map(static function (array $element) {
      return $element['#title'];
    }, $elements);
  }

  /**
   * Get attachment elements.
   *
   * @phpstan-return array<string, mixed>
   */
  private function getAttachmentElements(): array {
    $elements = $this->getWebform()->getElementsDecodedAndFlattened();

    $elementTypes = [
      'webform_entity_print_attachment:pdf',
      'os2forms_attachment',
    ];
    $elements = array_filter(
      $elements,
      static function (array $element) use ($elementTypes) {
        return in_array($element['#type'], $elementTypes, TRUE);
      }
    );

    return array_map(static function (array $element) {
      return $element['#title'];
    }, $elements);
  }

  /**
   * Get file elements.
   *
   * @phpstan-return array<string, mixed>
   */
  private function getFileElements(): array {
    $elements = array_filter(
      $this->getWebform()->getElementsDecodedAndFlattened(),
      static fn (array $element) => in_array($element['#type'] ?? NULL, self::FILE_ELEMENT_TYPES, TRUE)
    );

    // Options must be keyed by element key, which array_map preserves.
    return array_map(static fn (array $element) => $element['#title'], $elements);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return void
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $formState) {
    $actions = $formState->getValue(self::MEMO_ACTIONS)['actions'] ?? [];

    $definedActions = [];
    foreach ($actions as $index => $action) {
      if (!empty($action['action'])) {
        if (empty($action['url'])) {
          $formState->setErrorByName(
            self::MEMO_ACTIONS . '][actions][' . $index . '][url',
            $this->t('Url for action %action is required.', [
              '%action' => MeMoHelper::getTranslatedActionName($action['action']),
            ])
          );
        }
        else {
          $url = $action['url'];
          // Add warning if URL contains tokens.
          if (preg_match('/\[[a-z_:]+/', $url)) {
            $message = $this->t('Make sure that the tokens in the URL <code>@url</code> for action %action expands to an absolute URL, i.e. something starting with <code>https://</code>.', [
              '@url' => $url,
              '%action' => MeMoHelper::getTranslatedActionName($action['action']),
            ]);
            $this->messenger()->addWarning($message);
            continue;
          }
          if ($message = MeMoHelper::validateActionUrl($url, $action)) {
            $formState->setErrorByName(self::MEMO_ACTIONS . '][actions][' . $index . '][url', $message);
          }
        }
        if (isset($definedActions[$action['action']])) {
          $formState->setErrorByName(
            self::MEMO_ACTIONS . '][actions][' . $index . '][action',
            $this->t('Action %action already defined.', [
              '%action' => MeMoHelper::getTranslatedActionName($action['action']),
            ])
          );
        }
        $definedActions[$action['action']] = $action;
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return void
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $formState) {
    parent::submitConfigurationForm($form, $formState);

    $memoMessage = $formState->getValue(self::MEMO_MESSAGE);
    $memoMessage[self::ATTACHMENT_ELEMENTS] = Checkboxes::getCheckedCheckboxes((array) ($memoMessage[self::ATTACHMENT_ELEMENTS] ?? []));
    $this->configuration[self::MEMO_MESSAGE] = $memoMessage;

    // Filter out actions with no action set.
    $actions = $formState->getValue(self::MEMO_ACTIONS);
    $actions['actions'] = array_values(array_filter(
      $actions['actions'],
      static function (array $action) {
        return !empty($action['action']);
      }
    ));
    $this->configuration[self::MEMO_ACTIONS] = $actions;

    $this->configuration['debug'] = (bool) $formState->getValue('debug');

    $additional = $formState->getValue(self::ADDITIONAL);
    // Clean up states.
    $additional[self::STATES] = array_values(array_filter($additional[self::STATES]));
    $this->configuration[self::ADDITIONAL] = $additional;
  }

  /**
   * {@inheritdoc}
   *
   * The digital post context needs to be set during preSave in case a
   * digital signature handler is in involved. This is to ensure address html
   * is injected during the rendering of the attachment pdf for signing, cf.
   * Os2formsDigitalPostSubscriber::onPrintRender.
   *
   * @phpstan-return void
   */
  public function preSave(WebformSubmissionInterface $webform_submission) {
    parent::preSave($webform_submission);

    $this->helper->setContext($webform_submission, $this->handler_id);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return void
   */
  public function postSave(WebformSubmissionInterface $webformSubmission, $update = TRUE) {
    $submissionState = $webformSubmission->getWebform()->getSetting('results_disabled') ? WebformSubmissionInterface::STATE_COMPLETED : $webformSubmission->getState();
    $enabledStates = (array) ($this->configuration[self::ADDITIONAL][self::STATES] ?? NULL);
    if (!in_array($submissionState, $enabledStates)) {
      return;
    }

    $this->helper->createJob($webformSubmission, $this->configuration);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return void
   */
  public function postDelete(WebformSubmissionInterface $webformSubmission) {
    $this->helper->deleteMessages([$webformSubmission]);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return void
   */
  public function postPurge(array $webformSubmissions) {
    $this->helper->deleteMessages($webformSubmissions);
  }

}
