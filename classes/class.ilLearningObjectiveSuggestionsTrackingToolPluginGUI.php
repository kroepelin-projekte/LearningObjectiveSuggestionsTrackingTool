<?php

use ILIAS\UI\Component\Input\Container\Form\Standard;
use SRAG\ILIAS\Plugins\LearningObjectiveSuggestions\Config\CourseConfig;
use Mpdf\MpdfException;
use Twig\Error\LoaderError;
use Twig\Error\SyntaxError;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\PdfParser\Type\PdfTypeException;
use ILIAS\DI\Container;
use ILIAS\UI\Factory;
use ILIAS\UI\Renderer;
use ILIAS\Container\InternalDomainService;
use ILIAS\Filesystem\Stream\Streams;

/**
 * @ilCtrl_isCalledBy ilLearningObjectiveSuggestionsTrackingToolPluginGUI: ilPCPluggedGUI
 * @ilCtrl_isCalledBy ilLearningObjectiveSuggestionsTrackingToolPluginGUI: ilUIPluginRouterGUI
 * /
 */
class ilLearningObjectiveSuggestionsTrackingToolPluginGUI extends ilPageComponentPluginGUI implements ilCtrlSecurityInterface
{
    public const string CMD_PRINT_CERTIFICATE = 'printCertificate';

    public const string CMD_CREATE = 'create';

    public const string CMD_EDIT = 'edit';

    public const string CMD_UPDATE = 'update';

    public const string CMD_CANCEL = 'cancel';

    private const string BUTTON_STYLE_PATTERN = '/^[a-zA-Z][a-zA-Z0-9]*$/';

    private $tpl;

    private Container $dic;

    private ilCtrlInterface $ctrl;

    private ilPlugin $pl;

    private Factory $factory;

    private Renderer $renderer;

    private int $userId;

    private string $buttonStyle = '';

    private int $courseRefId = 0;

    public function __construct()
    {
        global $DIC;

        parent::__construct();
        $this->dic = $DIC;
        $this->ctrl = $this->dic->ctrl();
        $this->pl = ilLearningObjectiveSuggestionsTrackingToolPlugin::getInstance();
        $this->lng = $this->dic->language();
        $this->factory = $this->dic->ui()->factory();
        $this->renderer = $this->dic->ui()->renderer();
        $this->userId = $DIC->user()->getId();
    }

    /**
     * @return array|string[]
     */
    public function getUnsafeGetCommands(): array
    {
        return [
            self::CMD_CREATE,
            self::CMD_PRINT_CERTIFICATE
        ];
    }

    /**
     * @return array|string[]
     */
    public function getSafePostCommands(): array
    {
        return [];
    }

    /**
     * Commands
     *
     * @return void
     * @throws ilCtrlException
     */
    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd();

        $commands = [
            self::CMD_CREATE,
            self::CMD_UPDATE,
            self::CMD_EDIT,
            self::CMD_CANCEL,
            self::CMD_PRINT_CERTIFICATE
        ];
        if (in_array($cmd, $commands)) {
            $this->$cmd();
        }
    }

    /**
     * @return void
     * @throws ilCtrlException
     */
    public function insert(): void
    {
        global $DIC;

        $DIC->ctrl()->redirectByClass(self::class, 'create');
    }

    /**
     * Override Method of ilPageComponentPluginGUI()
     * Creating the editing dialog (opening config after the first time)
     *
     * @return void
     * @throws ilCtrlException
     */
    public function edit(): void
    {
        global $DIC;

        $form = $this->buildConfigForm();
        $DIC->ui()->mainTemplate()->setContent($this->renderer->render($form));
    }

    /**
     * @throws ilCtrlException
     */
    public function buildConfigForm(): Standard
    {
        global $DIC;

        $properties = $this->getProperties();

        $field = $this->factory->input()->field();
        $storedRefId = (int) ($properties['ref_id'] ?? 0);
        $inputRefId = $field->text($this->plugin->txt('ref_id'))
                            ->withRequired(true)
                            ->withValue($storedRefId > 0 ? (string) $storedRefId : null);

        $inputEntryTest = $field->checkbox($this->plugin->txt('entry_test_display'))
                            ->withValue(!empty($properties['entry_test']));

        $refinery = $DIC->refinery();
        $inputButtonStyle = $field->text(
            $this->plugin->txt('button_style'),
            $this->plugin->txt('button_style_info')
        )->withValue((string) ($properties['button_style'] ?? ''))
         ->withAdditionalTransformation($refinery->custom()->transformation(
             static fn($value): string => trim((string) $value)
         ))
         ->withAdditionalTransformation($refinery->custom()->constraint(
             static fn(string $value): bool => $value === '' || preg_match(self::BUTTON_STYLE_PATTERN, $value) === 1,
             $this->plugin->txt('button_style_invalid')
         ));

        $form = $this->factory->input()->container()->form()->standard(
            $DIC->ctrl()->getFormAction($this, 'update'),
            [
                'ref_id' => $inputRefId,
                'entry_test' => $inputEntryTest,
                'button_style' => $inputButtonStyle
            ]
        );

        return $form;
    }

    /**
     * @return void
     */
    public function create(): void
    {
        global $DIC;

        $properties = [];
        if ($this->createElement($properties)) {
            $tpl = $DIC->ui()->mainTemplate();
            $tpl->setOnScreenMessage('success', $this->plugin->txt('tracking_tool_created'), true);
            $this->returnToParent();
        }

    }

    /**
     * Override Method of ilPageComponentPluginGUI()
     *
     * Update config (save Form)
     *
     * @return void
     * @throws ilCtrlException
     */
    public function update(): void
    {
        global $DIC;

        $tpl = $DIC->ui()->mainTemplate();
        $form = $this->buildConfigForm()->withRequest($DIC->http()->request());
        $formData = $form->getData();

        if ($formData === null) {
            $tpl->setContent($this->renderer->render($form));
            return;
        }

        $refId = (int) ($formData['ref_id'] ?? 0);
        if (!self::isValidCourseRefId($refId)) {
            $tpl->setOnScreenMessage('failure', $this->plugin->txt('updated_failure'));
            $tpl->setContent($this->renderer->render($form));
            return;
        }

        $properties = $this->getProperties();
        $properties['ref_id'] = $refId;
        $properties['entry_test'] = (bool) $formData['entry_test'];
        $properties['button_style'] = $formData['button_style'];

        if ($this->updateElement($properties)) {
            $tpl->setOnScreenMessage('success', $this->plugin->txt('updated_success'), true);
            $this->returnToParent();
        }
    }

    /**
     * Cancel button - cancel editing
     */
    public function cancel(): void
    {
        $this->returnToParent();
    }

    /**
     * HTML Content
     *
     * @param       $a_mode
     * @param array $a_properties
     * @param       $plugin_version
     * @return string
     * @throws ilTemplateException
     * @throws ilCtrlException
     * @throws ilSystemStyleException
     */
    public function getElementHTML($a_mode, array $a_properties, $plugin_version): string
    {
        global $DIC;

        if ($DIC->user()->isAnonymous()) {
            return ' ';
        }

        try {
            $buttonStyle = (string) ($a_properties['button_style'] ?? '');
            $this->buttonStyle = preg_match(self::BUTTON_STYLE_PATTERN, $buttonStyle) === 1 ? $buttonStyle : '';
            $refId = (int) ($a_properties['ref_id'] ?? 0);

            if (!self::isValidCourseRefId($refId)) {
                if ($a_mode !== ilPageObjectGUI::EDIT && $a_mode !== ilPageObjectGUI::PREVIEW) {
                    return ' ';
                }
                return htmlspecialchars($this->pl->txt('updated_failure'), ENT_QUOTES);
            }
            $this->courseRefId = $refId;

            $isEditor = $a_mode === ilPageObjectGUI::EDIT || $a_mode === ilPageObjectGUI::PREVIEW;
            $isMember = true;
            if ($a_mode === 'presentation' && !empty($a_properties)) {
                $isMember = ilCourseParticipants::getInstance($refId)->isAssigned($DIC->user()->getId());
            }

            $this->pluginTemplate();

            if (!empty($a_properties) && !$isMember) {
                // non-members (e.g. admins): head only
                $this->setTemplateBlock('', '', null, true);
            } elseif (!empty($a_properties)) {
                $learningObjectives = TrackingTool::getTrackingToolLearningObjectives(
                    $DIC->user()->getId(),
                    (string) $refId
                );

                $notRecommendedLearningObjectives = [];
                foreach ($learningObjectives as $key => $learningObjective) {
                    if (!$learningObjective['suggested']) {
                        $notRecommendedLearningObjectives[$key] = $learningObjective;
                        unset($learningObjectives[$key]);
                    }
                }

                $this->buildAccordionHtml(
                    $learningObjectives,
                    $notRecommendedLearningObjectives,
                    (string) $refId,
                    isset($a_properties['entry_test']) && (bool) $a_properties['entry_test'],
                    $isEditor || $notRecommendedLearningObjectives !== []
                );
            }
            return $this->tpl->get();
        } catch (\Throwable $e) {
            // Never let the tracking tool break the surrounding page; log and render nothing.
            $DIC->logger()->root()->error(
                'TrackingTool (' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_ID . '): '
                . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
            );
            $DIC->logger()->root()->error($e->getTraceAsString());

            return ' ';
        }
    }

    /**
     * True if the ref_id points to an existing, non-deleted course.
     */
    private static function isValidCourseRefId(int $refId): bool
    {
        return $refId > 0
            && ilObject::_exists($refId, true, 'crs')
            && !ilObject::_isInTrash($refId);
    }

    /**
     * @throws ilCtrlException
     */
    private function getModal()
    {
        $modalFormAction = $this->dic->ctrl()->getFormActionByClass(
            [ilUIPluginRouterGUI::class, ilLearningObjectiveSuggestionsTrackingToolPluginGUI::class],
            self::CMD_PRINT_CERTIFICATE
        );

        $participationCertificatePlugin = ilParticipationCertificatePlugin::getInstance();

        $userId = $this->dic->user()->getId();

        $userData = ilPartCertUsersData::getData($participationCertificatePlugin, [$userId]);
        $firstname = ($userData[$userId] ?? null)?->getPartCertFirstname();
        $lastname = ($userData[$userId] ?? null)?->getPartCertLastname();

        $firstnameField = $this->factory->input()->field()->text($this->pl->txt('firstname'))
                                        ->withDedicatedName('firstname')
                                        ->withValue($firstname ?? '')
                                        ->withDisabled(!empty($firstname));

        $lastnameField = $this->factory->input()->field()->text($this->pl->txt('lastname'))
                                       ->withDedicatedName('lastname')
                                       ->withValue($lastname ?? '')
                                       ->withDisabled(!empty($lastname));

        $hiddenFirstnameField = $this->factory->input()->field()->hidden()
                                       ->withDedicatedName('hidden_firstname')
                                       ->withValue($firstname ?? '');

        $hiddenLastnameField = $this->factory->input()->field()->hidden()
                                              ->withDedicatedName('hidden_lastname')
                                              ->withValue($lastname ?? '');

        $sectionUserData = $this->factory->input()->field()->section(
            [
                'firstname' => $firstnameField,
                'lastname' => $lastnameField,
                'hidden_firstname' => $hiddenFirstnameField,
                'hidden_lastname' => $hiddenLastnameField
            ],
            '',
            ''
        )->withDedicatedName('user_data');

        $userFields['user_data'] = $sectionUserData;

        $sectionInfo = $this->factory->input()->field()->section(
            [],
            '',
            $this->pl->txt('modal_box_info')
        );

        $info['info'] = $sectionInfo;

        $courses = $this->getUserCourses($userId);

        $optionsFields = [];
        $coursesWithActivatedEMentoring = [];

        foreach ($courses as $course) {
            $courseRefId = $this->getCourseRefId($course['obj_id']);
            $certificateAccess = new ilParticipationCertificateAccess($courseRefId);

            if ($certificateAccess->hasCurrentUserPrintAccess(true)) {
                $checkboxes = [];

                $checkboxes['course_suggested_courses_' . $course['obj_id']] = $this->factory->input()->field()->checkbox(
                    $this->pl->txt('suggested_courses')
                )->withDedicatedName('course_suggested_courses_' . $course['obj_id']);

                $checkboxes['course_not_suggested_courses_' . $course['obj_id'] ] = $this->factory->input()->field()->checkbox(
                    $this->pl->txt('not_suggested_courses')
                )->withDedicatedName('course_not_suggested_courses_'  . $course['obj_id']);

                $checkboxes['course_final_test_' . $course['obj_id']] = $this->factory->input()->field()->checkbox(
                    $this->pl->txt('final_test')
                )->withDedicatedName('course_final_test_' . $course['obj_id']);

                $userCourseRefIds = ilObject::_getAllReferences($course['obj_id']);
                $userCourseRefId = array_shift($userCourseRefIds);

                $eMentoring = (bool) ilParticipationCertificateConfig::getConfig('enable_ementoring', $userCourseRefId);
                if($eMentoring) {
                    $coursesWithActivatedEMentoring[] = $course['obj_id'];
                }

                $sectionCheckboxes = $this->factory->input()->field()->section(
                    $checkboxes,
                    htmlspecialchars(ilObjCourse::_lookupTitle($course['obj_id'])),
                    ''
                )->withDedicatedName('options_'  . $course['obj_id']);

                $optionsFields['course_' . $course['obj_id']] = $sectionCheckboxes;
            }
        }

        if (!empty($coursesWithActivatedEMentoring)) {
            $checkboxesEmentoring['homework'] = $this->factory->input()->field()->checkbox(
                $this->pl->txt('homework')
            )->withDedicatedName('homework');

            $checkboxesEmentoring['sessions'] = $this->factory->input()->field()->checkbox(
                $this->pl->txt('sessions')
            )->withDedicatedName('sessions');

            $sectionEmentoring = $this->factory->input()->field()->section(
                $checkboxesEmentoring,
                htmlspecialchars($this->pl->txt('ementoring')),
                ''
            )->withDedicatedName('ementoring');

            $optionsFields['ementoring'] = $sectionEmentoring;
        }
        $fields = array_merge($userFields, $info, $optionsFields);

        $modal = $this->factory->modal()->roundtrip(
            $this->pl->txt('print_certificate'),
            [],
            $fields,
            $modalFormAction
        )->withDedicatedName('tracking-tool-modal')
         ->withSubmitLabel($this->pl->txt('modal_box_submit_button'))
         ->withOnLoadCode(function ($id) {
                return <<<JS
          
                const modal = $('#$id');
                const form = $('#$id .modal-footer form');
                const formBody = $('#$id .modal-body form');
                const formHeader = $('#$id .modal-header form');
                const closeButton = formHeader.find('button').first();
                const submitButton = form.find('button').first();

                const firstname = $('#$id input[name="form/user_data/firstname"]');
                const lastname = $('#$id input[name="form/user_data/lastname"]');
                const eMentoring = $('#$id fieldset[data-il-ui-input-name="form/ementoring"] input[name="form/ementoring"]');
                const homework = $('#$id fieldset[data-il-ui-input-name="form/homework"]');
                const sessions = $('#$id fieldset[data-il-ui-input-name="form/sessions"]');
                
                submitButton.attr('disabled', true);
                
                function toggleButton() {
                    if (firstname.val().length === 0 || lastname.val().length === 0) {
                        submitButton.prop('disabled', true);
                    } else {
                        submitButton.prop('disabled', false);
                    }
                }
                
                function redirection() {
                    const redirectUrl = new URL(window.location.href);
                    redirectUrl.searchParams.delete('tracking_tool_ref_id');
                    window.location.href = redirectUrl.toString();
                }
                
                toggleButton();
                
                firstname.change(function() {
                 toggleButton();
                });
                
                 lastname.change(function() {
                   toggleButton()
                });
                
                closeButton.click(function() {
                   redirection();
                });
                
                modal.on('submit', '.modal-body form', function(e) {
                  e.preventDefault();
                  
                  const formData = new FormData(this);
                  
                  $.ajax({
                    url: formBody.attr('action'),
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function (data) {
                        if (data.success && data.pdf_base64) {
                            // Convert Base64 string to binary data
                            const byteChars = atob(data.pdf_base64);
                            const byteNumbers = new Array(byteChars.length);
                            for (let i = 0; i < byteChars.length; i++) {
                                byteNumbers[i] = byteChars.charCodeAt(i);
                            }
                            const byteArray = new Uint8Array(byteNumbers);
                    
                            // Create a Blob (PDF)
                            const blob = new Blob([byteArray], { type: 'application/pdf' });
                    
                            // Create a download URL
                            const url = URL.createObjectURL(blob);
                    
                            // Trigger download
                            const link = document.createElement('a');
                            link.href = url;
                            link.download = 'certificate.pdf';
                            document.body.appendChild(link);
                            link.click();
                            document.body.removeChild(link);
                    
                            // Free memory
                            URL.revokeObjectURL(url);
                    
                            // 5) Redirect after download
                            redirection();
                        } else {
                            redirection();
                        }
                    },
                    error: function (xhr, status, error) {
                        redirection()
                    }
                });
                
           });
        JS;
            });
        ;

        return $modal->withOnLoad($modal->getShowSignal());
    }

    /**
     * @return void
     * @throws ilSystemStyleException
     * @throws ilTemplateException
     */
    private function pluginTemplate(): void
    {
        $template = $this->dic->ui()->mainTemplate();
        $template->addCss(LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/css/tracking-tool.css');
        $template->addJavaScript(LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/js/tracking-tool.js');

        $this->tpl = new ilTemplate(
            'tpl.tracking-tool.html',
            true,
            true,
            'public/' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY,
            ilGlobalTemplateInterface::DEFAULT_BLOCK,
            true
        );
    }

    /**
     * @param array       $learningObjectives
     * @param array       $learningObjectivesNotRecommended
     * @param string|null $propertiesRefId
     * @param bool        $propertiesEntryTest
     * @return void
     * @throws ilCtrlException
     * @throws Exception
     */
    private function buildAccordionHtml(
        array $learningObjectives,
        array $learningObjectivesNotRecommended,
        ?string $propertiesRefId = null,
        bool $propertiesEntryTest = false,
        bool $showNotSuggestedTitle = true
    ): void {
        global $DIC;

        $index = 1;

        $suggestedKeys = array_keys(array_filter($learningObjectives, function ($target) {
            return !empty($target['suggested']) && $target['suggested'] === true;
        }));
        $totalSuggestions = count($suggestedKeys);

        $navigationHistory = $DIC['ilNavigationHistory']->getItems();

        $lastVisitedObjId = null;
        foreach ($navigationHistory as $historyItem) {
            $historyItemObjectId = ilObject::_lookupObjectId($historyItem['ref_id']);

            foreach ($learningObjectives as $key => $learningObjective) {
                if ($historyItem['type'] === 'crs' &&
                    $historyItemObjectId == $key
                ) {
                    $lastVisitedObjId = $historyItemObjectId;
                    break;
                }
            }

            if (!empty($lastVisitedObjId)) {
                break;
            }
        }

        $htmlSuggestedCourses = $this->getAccordionHtml(
            $learningObjectives,
            $index,
            $lastVisitedObjId,
            false,
            $suggestedKeys,
            $totalSuggestions
        );

        $courseRefId = $this->fetchUrlParameter('tracking_tool_ref_id');

        $htmlNotSuggestedCourses = $this->getAccordionHtml(
            $learningObjectivesNotRecommended,
            $index,
            $lastVisitedObjId,
            true
        );

        $type = ilObject::_lookupType($propertiesRefId, true);

        if (!empty($propertiesRefId) && $type === 'crs') {
            $courseObjId = ilObjCourse::_lookupObjectId($propertiesRefId);
            if ($propertiesEntryTest) {
                $htmlNotSuggestedCourses .= '<div class="container-initial-test-button">' . $this->buildEntryTestButton($courseObjId) . '</div>';
            }
        }

        if (!empty($courseRefId)) {
            $this->ctrl->setParameterByClass(
                self::class,
                'tracking_tool_ref_id',
                $courseRefId
            );

            $htmlNotSuggestedCourses .= $this->renderer->render(
                component: [$this->getModal()]
            );
        }

        $this->setTemplateBlock($htmlSuggestedCourses, $htmlNotSuggestedCourses, $propertiesRefId, $showNotSuggestedTitle);
    }

    /**
     * @throws ilCtrlException
     */
    private function getAccordionHtml(
        array $learningObjectives,
        int &$index,
        $lastVisitedObjId,
        bool $notRecommendedCourses = false,
        ?array $suggestedKeys = null,
        ?int $totalSuggestions = null
    ): string {
        $html = '';

        foreach ($learningObjectives as $learningObjectiveObjId => $learningObjective) {
            $classStatusCourses = 'completed';
            if ($learningObjective['count_completed_courses'] < count($learningObjective['courses'])) {
                $classStatusCourses = 'not-completed';
                $checkIcon = 'not-completed.svg';
            } else {
                $checkIcon = 'passed.svg';
            }

            $courseRefId = $this->getCourseRefId($learningObjectiveObjId);
            $this->setRefIdAsClassParameter($courseRefId);
            $courseLink = $this->getCourseLink();

            $suggestedCoursesExist = false;
            $countWeightSymbols = 0;
            if ($suggestedKeys !== null) {
                $suggestedCoursesExist = true;

                if (($suggestedIndex = array_search($learningObjectiveObjId, $suggestedKeys)) !== false) {
                    if ($suggestedIndex === 0) {
                        $countWeightSymbols = 3;
                    } elseif ($suggestedIndex === $totalSuggestions - 1) {
                        $countWeightSymbols = 1;
                    } else {
                        $countWeightSymbols = 2;
                    }
                }
            }

            $htmlIconsAlert = '';
            for ($i = 1; $i <= $countWeightSymbols; $i++) {

                if ($learningObjective['count_completed_courses'] === count($learningObjective['courses'])) {
                    $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-completed.svg" class="icon-weight">';
                } else {
                    $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert.svg" class="icon-weight">';
                }
            }

            if ($suggestedCoursesExist) {
                if ($countWeightSymbols === 1) {
                    $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
                    $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
                } elseif ($countWeightSymbols === 2) {
                    $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
                }
            } else {
                $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
                $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
                $htmlIconsAlert .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/alert-secondary.svg" class="icon-weight">';
            }

            $html .= '<div class="tracking-tool-accordion-item">';
            if ($learningObjective['suggested']) {
                $html .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/tree_col.svg" class="tracking-tool-tree-icon tracking-tool-active" data-action="collapse">';
            } else {
                $html .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/tree_col.svg" class="tracking-tool-tree-icon" data-action="expand">';
            }
            $html .= '<span class="learning-objective-title">';
            $html .= '<a href="' . htmlspecialchars($courseLink, ENT_QUOTES) . '">'
                . htmlspecialchars((string) $learningObjective['txt'], ENT_QUOTES) . '</a>';
            $html .= '</span>';

            if ($lastVisitedObjId == $learningObjectiveObjId) {
                $html .= '<span class="last-visited triangle"></span>';
            }

            $html .= '<span class="icon-check icon-check-' . $classStatusCourses . '">';
            $html .= '<img src="' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/' . $checkIcon . '">';
            $html .= '</span>';

            $html .= '<span class="count-courses ' . $classStatusCourses . '-courses">' . sprintf(
                $this->pl->txt('count_courses_of'),
                $learningObjective['count_completed_courses'],
                count($learningObjective['courses'])
            ) . '</span>';
            if(!$notRecommendedCourses) {
                $html .= '<div class="container-weight">';
                $html .= '<span class="weight">' . $htmlIconsAlert . '</span>';
                $html .= '</div>';
            }
            $html .= '</div>';

            $sectionRequiredPercentage = isset($learningObjective['required_percentage'])
                ? (int) $learningObjective['required_percentage']
                : null;

            // Kept even without line: tracking-tool.js expects it between item and panel.
            $html .= '<div class="container-percent-line">';
            if ($sectionRequiredPercentage !== null) {
                $html .= '<div class="percent-line" style="width: ' . $sectionRequiredPercentage . '%;">';
                $html .= '<div class="percent-line-percent"><span>' . $sectionRequiredPercentage . '%</span></div>';
                $html .= '<div class="line">';
                $html .= '<div></div>';
                $html .= '</div>';
                $html .= '</div>';
            }
            $html .= '</div>';

            $html .= '<div class="tracking-tool-panel" id="tracking-tool-panel-' . $learningObjectiveObjId . '-' . $this->userId . '">';
            $html .= '<div class="tracking-tool-test-required-percentage">';
            $html .= '</div>';

            $html .= $this->buildAccordionDropdownHtml($learningObjective['courses']);

            if ($sectionRequiredPercentage !== null) {
                $html .= '<div class="percent-line" style="width: ' . $sectionRequiredPercentage . '%;">';
                $html .= '<div class="percent-line-percent"><span></span></div>';
                $html .= '<div class="line">';
                $html .= '<div></div>';
                $html .= '</div>';
                $html .= '</div>';
            }


            $html .= '</div>';

            $index++;
        }
        return $html;
    }

    /**
     * @param int $courseObjId
     * @return string
     * @throws ilCtrlException
     */
    private function buildEntryTestButton(
        int $courseObjId
    ): string {
        $entryTest = $this->getDataEntryTest($courseObjId);

        if (!empty($entryTest)) {
            $linkEntryTestResults = $this->buildEntryTestResultsLink((int) $entryTest['itest']);
            return $this->renderActionLink(
                $this->factory->symbol()->icon()->standard('tst', ''),
                $this->pl->txt('entry_test_button'),
                $this->toAbsoluteUri($linkEntryTestResults)
            );
        }
        return '';
    }

    private function renderActionLink(
        \ILIAS\UI\Component\Symbol\Icon\Icon $icon,
        string $label,
        \ILIAS\Data\URI $target,
        string $modifierClass = ''
    ): string {
        if ($this->buttonStyle !== '') {
            return $this->wrapAction($this->renderContentStyleAction($icon, $label, (string) $target), $modifierClass);
        }
        return $this->renderAction($this->factory->link()->bulky($icon, $label, $target), $modifierClass);
    }

    // KS links carry no own class, the wrapper scopes the plugin CSS.
    private function renderAction(
        \ILIAS\UI\Component\Component $component,
        string $modifierClass = ''
    ): string {
        return $this->wrapAction($this->renderer->render($component), $modifierClass);
    }

    private function wrapAction(string $html, string $modifierClass = ''): string
    {
        return '<div class="' . trim('tracking-tool-action ' . $modifierClass) . '">' . $html . '</div>';
    }

    // Own <a> as KS links take no custom class; format on the inner div, else Delos a:hover overrides it. $attributes must be trusted.
    private function renderContentStyleAction(
        \ILIAS\UI\Component\Symbol\Icon\Icon $icon,
        string $label,
        string $href,
        string $attributes = ''
    ): string {
        return '<a class="tracking-tool-action-cs" href="' . htmlspecialchars($href, ENT_QUOTES) . '"' . $attributes . '>'
            . '<div class="ilc_section_' . $this->buttonStyle . ' tracking-tool-action-cs-body">'
            . $this->renderer->render($icon)
            . '<span>' . htmlspecialchars($label, ENT_QUOTES) . '</span></div></a>';
    }

    private function toAbsoluteUri(string $relativeLink): \ILIAS\Data\URI
    {
        return new \ILIAS\Data\URI(rtrim(ILIAS_HTTP_PATH, '/') . '/' . ltrim($relativeLink, '/'));
    }

    /**
     * @param int $objId
     * @return array
     */
    public static function getDataEntryTest(int $objId): array
    {
        global $DIC;

        $ilDB = $DIC->database();

        $result = $ilDB->queryF(
            "SELECT * FROM loc_settings
              WHERE obj_id = %s AND itest > 0",
            ['integer'],
            [$objId]
        );

        $data = [];
        while ($row = $ilDB->fetchAssoc($result)) {
            $data = $row;
        }
        return $data;
    }

    private function buildAccordionDropdownHtml(array $learningObjectiveCourses): string
    {
        $html = '';
        foreach ($learningObjectiveCourses as $course) {
            $testPercentage = (int) ($course['test_percentage'] ?? 0);
            $html .= '<div class="accordion-content">' . htmlspecialchars((string) $course['title'], ENT_QUOTES) . '<span class="percentage">' . $testPercentage . '%</span></div>';
            $html .= '<div class="tracking-tool-progress-container">';

            // Fallbacks for ParticipationCertificate < 3.6.1, which lacks these keys.
            $passed = (bool) ($course['passed'] ?? (
                $course['test_percentage'] > 0 && $course['test_percentage'] >= ($course['test_required_percentage'] ?? 0)
            ));
            $requiredPercentage = (int) ($course['required_percentage'] ?? $course['test_required_percentage'] ?? 0);
            // Passed rows show a full green bar; the percentage text keeps the real value.
            if ($passed) {
                $html .= '<div class="progress-bar-percentage-completed" style="width: 100%;"></div>';
            } else {
                $html .= '<div class="target-line" style="width: ' . $requiredPercentage . '%;"></div>';
                $html .= '<div class="progress-bar" style="width: ' . $testPercentage . '%;"></div>';
            }
            $html .= '</div>';
        }
        return $html;
    }

    /**
     * @param int $crsObjectId
     * @return int|mixed
     */
    private function getCourseRefId(int $crsObjectId): mixed
    {
        $references = ilObject::_getAllReferences($crsObjectId);

        // Return the first reference ID if available, otherwise return 0
        return !empty($references) ? array_values($references)[0] : 0;
    }

    /**
     * @throws ilCtrlException
     */
    private function getCourseLink(): string
    {
        return $this->dic->ctrl()->getLinkTargetByClass(ilRepositoryGUI::class);
    }

    /**
     * @param $refId
     * @return void
     * @throws ilCtrlException
     */
    private function setRefIdAsClassParameter($refId): void
    {
        $this->ctrl->setParameterByClass(
            'ilrepositorygui',
            'ref_id',
            $refId
        );
    }

    /**
     * @param string      $htmlSuggestedCourses
     * @param string      $htmlNotSuggestedCourses
     * @param string|null $propertiesRefId
     * @return void
     * @throws ilCtrlException
     */
    private function setTemplateBlock(
        string $htmlSuggestedCourses,
        string $htmlNotSuggestedCourses,
        ?string $propertiesRefId = null,
        bool $showNotSuggestedTitle = true
    ): void {
        if ($showNotSuggestedTitle) {
            $this->tpl->setCurrentBlock('not_suggested_courses_title');
            $this->tpl->setVariable('NOT_SUGGESTED_COURSES_TITLE', $this->pl->txt('not_suggested_courses_title'));
            $this->tpl->parseCurrentBlock();
        }

        $this->tpl->setCurrentBlock('tracking_tool');
        $this->setVariables($htmlSuggestedCourses, $htmlNotSuggestedCourses, $propertiesRefId);
        $this->tpl->parseCurrentBlock();
    }

    /**
     * @param string      $htmlSuggestedCourses
     * @param string      $htmlNotSuggestedCourses
     * @param string|null $propertiesRefId
     * @return void
     * @throws ilCtrlException
     * @throws Exception
     */
    private function setVariables(
        string $htmlSuggestedCourses,
        string $htmlNotSuggestedCourses,
        ?string $propertiesRefId = null
    ): void {
        $this->tpl->setVariable('TITLE', $this->pl->txt('title'));
        $this->tpl->setVariable('SUBTITLE', $this->pl->txt('subtitle'));
        $this->tpl->setVariable('DESCRIPTION', $this->pl->txt('description'));
        // str_replace, not sprintf: the texts (also local overrides) contain a literal "%".
        $learningSuggestion = str_replace('%s', $this->getRequiredPercentageText(), $this->pl->txt('learning_suggestion'));
        $this->tpl->setVariable('LEARNING_SUGGESTION', $learningSuggestion . ' <span class="lets-get-started">' . $this->pl->txt('lets_get_started') . '</span>');
        $this->tpl->setVariable('HTML_SUGGESTED_COURSES', $htmlSuggestedCourses);

        if(!empty($propertiesRefId)) {
            $courses = $this->getUserCourses($this->userId);

            $accessToPrint = false;
            foreach ($courses as $course) {
                $courseRefId = $this->getCourseRefId($course['obj_id']);
                $certificateAccess = new ilParticipationCertificateAccess($courseRefId);

                if ($certificateAccess->isSelfPrintEnabled()) {
                    $accessToPrint = true;
                }
            }

            if (!$accessToPrint) {
                $this->tpl->setVariable('PRINT_BUTTON', '');
            } else {
                $this->tpl->setVariable('PRINT_BUTTON', $this->renderActionLink(
                    $this->factory->symbol()->icon()->custom(
                        LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_DIRECTORY . '/templates/images/icon_file.svg',
                        ''
                    ),
                    $this->pl->txt('print_certificate_button'),
                    $this->toAbsoluteUri($this->buildPrintLink($propertiesRefId)),
                    'tracking-tool-action-print'
                ));
            }
        }

        $templateVariables = [
            'SUGGESTED_COURSES_TITLE' => $this->pl->txt('suggested_courses_title'),
            'NOT_SUGGESTED_COURSES_HTML' => $htmlNotSuggestedCourses,
            'LEGENDS_TEXT_LEGENDS' => $this->pl->txt('legends_text_legends'),
            'LEGENDS_TEXT_SOS' => $this->pl->txt('legends_text_sos'),
            'LEGENDS_TEXT_SOS_2' => $this->pl->txt('legends_text_sos_2'),
            'LEGENDS_TEXT_LAST_VISIT' => $this->pl->txt('legends_text_last_visit'),
            'LEGENDS_TEXT_LAST_VISIT_2' => $this->pl->txt('legends_text_last_visit_2'),
            'LEGENDS_TEXT_PERCENT' => $this->pl->txt('legends_text_percent'),
            'LEGENDS_TEXT_PERCENT_2' => $this->pl->txt('legends_text_percent_2'),
            'LEGENDS_TEXT_PERCENT_3' => $this->pl->txt('legends_text_percent_3'),
            'LEGENDS_TEXT_COMPLETED' => $this->pl->txt('legends_text_completed'),
            'LEGENDS_TEXT_COMPLETED_2' => $this->pl->txt('legends_text_completed_2')
        ];

        foreach ($templateVariables as $variable => $value) {
            $this->tpl->setVariable($variable, $value);
        }
    }

    /**
     * Current pass limit of the course's objectives, "80" or a range "50–80"; 60 without limit, on error or with ParticipationCertificate < 3.6.2.
     */
    private function getRequiredPercentageText(): string
    {
        $range = null;
        try {
            if ($this->courseRefId > 0 && method_exists(TrackingTool::class, 'getRequiredPercentageRange')) {
                $range = TrackingTool::getRequiredPercentageRange($this->courseRefId);
            }
        } catch (\Throwable $e) {
            // The head must never stay empty because of the limit lookup.
            $this->dic->logger()->root()->error(
                'TrackingTool (' . LearningObjectiveSuggestionsTrackingToolConstants::PLUGIN_ID . '): pass limit for the text failed: '
                . get_class($e) . ': ' . $e->getMessage()
            );
        }
        [$min, $max] = $range ?? [60, 60];

        return $min === $max ? (string) $min : $min . "\u{2013}" . $max;
    }

    /**
     * Link back to the page currently displaying the tracking tool (whatever container
     * it lives in), with tracking_tool_ref_id added so the print modal opens.
     * Fixed script instead of the client-controlled request path (XSS via path).
     */
    private function buildPrintLink(string $propertiesRefId): string
    {
        parse_str($this->dic->http()->request()->getUri()->getQuery(), $query);
        $query['tracking_tool_ref_id'] = (int) $propertiesRefId;

        return 'ilias.php?' . http_build_query($query);
    }

    /**
     * @param int $entryTestReId
     * @return string
     * @throws ilCtrlException
     */
    private function buildEntryTestResultsLink(
        int $entryTestReId
    ): string {

        $this->ctrl->setParameterByClass(
            'ilTestEvalObjectiveOrientedGUI',
            'ref_id',
            $entryTestReId
        );

        return $this->dic->ctrl()->getLinkTargetByClass([
            ilObjTestGUI::class,
            ilTestResultsGUI::class,
            ilTestEvalObjectiveOrientedGUI::class
        ]);
    }

    /**
     * @return void
     * @throws CrossReferenceException
     * @throws LoaderError
     * @throws MpdfException
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws SyntaxError
     * @throws arException
     * @throws ilCtrlException
     * @throws ilDateTimeException
     * @throws Exception
     */
    private function printCertificate(): void
    {
        $refinery = $this->dic->refinery();
        $request = $this->dic->http()->wrapper()->post();

        $firstname = '';
        if ($request->has('form/user_data/firstname')) {
            $firstname = trim($request->retrieve(
                'form/user_data/firstname',
                $refinery->kindlyTo()->string()
            ));
        } elseif ($request->has('form/user_data/hidden_firstname')) {
            $firstname = trim($request->retrieve(
                'form/user_data/hidden_firstname',
                $refinery->kindlyTo()->string()
            ));
        }

        $lastname = '';
        if ($request->has('form/user_data/lastname')) {
            $lastname = trim($request->retrieve(
                'form/user_data/lastname',
                $refinery->kindlyTo()->string()
            ));
        } elseif ($request->has('form/user_data/hidden_lastname')) {
            $lastname = trim($request->retrieve(
                'form/user_data/hidden_lastname',
                $refinery->kindlyTo()->string()
            ));
        }

        if (empty($firstname)) {
            $this->sendJsonResponse(['success' => false]);
        }

        if (empty($lastname)) {
            $this->sendJsonResponse(['success' => false]);
        }

        $eMentoring = false;
        $homework = false;
        if ($request->has('form/ementoring/homework')) {
            $homework = true;
            $eMentoring = true;
        }

        $sessions = false;
        if ($request->has('form/ementoring/sessions')) {
            $sessions = true;

            if (!$eMentoring) {
                $eMentoring = true;
            }
        }

        $userId = $this->dic->user()->getId();
        $courses = $this->getUserCourses($userId);

        $coursesToPrint = [];
        $printError = false;

        foreach ($courses as $course) {
            if ($request->has('form/options_' . $course['obj_id'] . '/course_suggested_courses_' . $course['obj_id'])) {
                $coursesToPrint[$course['obj_id']]['suggested_courses'] = true;
            }

            if ($request->has(
                'form/options_' . $course['obj_id'] . '/course_not_suggested_courses_' . $course['obj_id']
            )) {
                $coursesToPrint[$course['obj_id']]['additional_offer'] = true;
            }

            if ($request->has('form/options_' . $course['obj_id'] . '/course_final_test_' . $course['obj_id'])) {
                $coursesToPrint[$course['obj_id']]['final_test'] = true;
            }

            if (!empty($coursesToPrint[$course['obj_id']])) {
                $coursesToPrint[$course['obj_id']]['ref_id'] = $this->getCourseRefId($course['obj_id']);
            }
        }

        foreach ($coursesToPrint as $course) {
            $certificateAccess = new ilParticipationCertificateAccess($course['ref_id']);

            if (!$certificateAccess->isSelfPrintEnabled()) {
                $printError = true;
            }
        }

        if ($printError) {
            $tpl = $this->dic->ui()->mainTemplate();
            $tpl->setOnScreenMessage('failure', $this->lng->txt('no_permission'), true);
            $this->sendJsonResponse(['success' => false]);
        }

        $coursesToPrint = $this->excludeCoursesWithNoPrintPermission($coursesToPrint);

        if (empty($coursesToPrint)) {
            $tpl = $this->dic->ui()->mainTemplate();
            $tpl->setOnScreenMessage('failure', $this->pl->txt('no_courses_selected'), true);
            $this->sendJsonResponse(['success' => false]);
        }

        if ($firstname === '' || $lastname === '') {
            $this->sendJsonResponse(['success' => false]);
        }

        $participationCertificatePlugin = ilParticipationCertificatePlugin::getInstance();
        $userData = ilPartCertUsersData::getData($participationCertificatePlugin, [$userId]);
        $storedUserData = $userData[$userId] ?? null;

        $storedFirstname = trim((string) $storedUserData?->getPartCertFirstname());
        $storedLastname = trim((string) $storedUserData?->getPartCertLastname());

        $profileFieldsToSave = [];
        if ($storedFirstname === '') {
            $profileFieldsToSave['udf_firstname'] = trim($firstname);
        }

        if ($storedLastname === '') {
            $profileFieldsToSave['udf_lastname'] = trim($lastname);
        }

        if (!empty($profileFieldsToSave)) {
            $this->saveNameToProfile($profileFieldsToSave);
        }

        if (count(array_keys($coursesToPrint)) === 1) {
            $courseObjIdToPrint = array_key_first($coursesToPrint);
            $course = $coursesToPrint[$courseObjIdToPrint];

            $twigParser = new ilParticipationCertificateTwigParser(
                $course['ref_id'],
                [$this->userId],
                $eMentoring,
                false,
                null,
                true
            );

            $twigParser->parseData(
                true,
                true,
                $course['ref_id'],
                isset($course['suggested_courses']),
                isset($course['additional_offer']),
                isset($course['final_test']),
                $homework,
                $sessions,
                $firstname,
                $lastname
            );

        } else {
            $twigParser = new ilParticipationCertificateTwigParser(
                null,
                [$this->userId],
                $eMentoring,
                false,
                null,
                true
            );

            $domain = $this->dic->container()
                                ->internal()
                                ->domain();

            foreach ($coursesToPrint as $courseObjectId => $course) {
                $courseContainerId = $this->dic->repositoryTree()->getParentId($course['ref_id']);
                $groupRefId = $this->getGroupOfContainer($courseContainerId, $domain);
                $coursesToPrint[$courseObjectId]['group_id'] = $groupRefId;
            }

            $twigParser->parseDataMultipleCourses(
                $coursesToPrint,
                $firstname,
                $lastname,
                $this->dic->user()->getId(),
                true,
                $homework,
                $sessions
            );
        }
    }

    /**
     * @param int                   $containerRefId
     * @param InternalDomainService $domain
     * @return int|null
     * @throws ilDatabaseException
     * @throws ilObjectNotFoundException
     */

    public function getGroupOfContainer(
        int $containerRefId,
        $domain
    ): int|null {
        $containerObjectFactory = \ilObjectFactory::getInstanceByRefId($containerRefId);

        $itemPresentation = $domain
            ->content()
            ->itemPresentation(
                $containerObjectFactory,
                null,
                false
            );

        $items = $itemPresentation->getAllRefIds();

        if($items === null) {
            $items = [];
        }

        $groupRefId = null;
        foreach ($items as $itemRefId) {
            $itemObject = \ilObjectFactory::getInstanceByRefId($itemRefId);

            if ($itemObject->getType() === 'grp') {
                $groupRefId = (int) $itemRefId;

                break;
            }
        }
        return $groupRefId;
    }

    /**
     * @param array $coursesToPrint
     * @return array
     * @throws Exception
     */
    private function excludeCoursesWithNoPrintPermission(array $coursesToPrint): array
    {
        foreach ($coursesToPrint as $objId => $course) {
            $courseRefId = $this->getCourseRefId($objId);
            $certificateAccess = new ilParticipationCertificateAccess($courseRefId);

            if (!$certificateAccess->hasCurrentUserPrintAccess(true)) {
                unset($coursesToPrint[$objId]);
            }
        }
        return $coursesToPrint;
    }

    /**
     * @param int $userId
     * @return array
     */
    public static function getUserCourses(int $userId): array
    {
        global $DIC;
        $ilDB = $DIC->database();

        $courses = CourseConfig::get();
        $courseObjIds = array_map(function($config) {
            return $config->getCourseObjId();
        }, $courses);

        $uniqueCourseObjIds = array_values(array_unique($courseObjIds));

        $in = $ilDB->in('obj_id', $uniqueCourseObjIds, false, 'integer');

        $result = $ilDB->queryF(
            "SELECT * FROM obj_members
              WHERE usr_id = %s AND $in AND member = 1",
            ['integer'],
            [$userId]
        );

        $data = [];
        while ($row = $ilDB->fetchAssoc($result)) {
            $data[] = $row;
        }

        return $data;
    }

    /**
     * Returns the GET parameter as int, or null if it is missing or not an integer.
     */
    protected function fetchUrlParameter(string $param): ?int
    {
        $query = $this->dic->http()->wrapper()->query();
        if (!$query->has($param)) {
            return null;
        }

        $refinery = $this->dic->refinery();
        return $query->retrieve(
            $param,
            $refinery->byTrying([
                $refinery->kindlyTo()->int(),
                $refinery->always(null)
            ])
        );
    }

    /**
     * Writes the given names into the user-defined profile fields that the
     * ParticipationCertificate plugin uses for first and last name.
     *
     * @param array<string, string> $profileFieldsToSave e.g. ['udf_firstname' => 'Anna']
     */
    private function saveNameToProfile(array $profileFieldsToSave): void
    {
        $user = $this->dic->user();
        $profileData = $user->getProfileData();
        $changed = false;

        foreach ($profileFieldsToSave as $configKey => $value) {
            $config = ilParticipationCertificateConfig::where(['config_key' => $configKey])->first();
            $fieldId = $config?->getConfigValue();
            if ($fieldId === null || $fieldId === '') {
                continue;
            }

            // Additional profile fields are stored as a list of values per field.
            $profileData = $profileData->withAdditionalFieldByIdentifier((string) $fieldId, [$value]);
            $changed = true;
        }

        if ($changed) {
            $user->withProfileData($profileData)->update();
        }
    }

    /**
     * Sends a JSON response to the (AJAX) client and ends the request.
     */
    private function sendJsonResponse(array $data): never
    {
        $http = $this->dic->http();
        $response = $http->response()
                         ->withHeader('Content-Type', 'application/json')
                         ->withBody(Streams::ofString(json_encode($data)));
        $http->saveResponse($response);
        $http->sendResponse();
        $http->close();
    }
}
